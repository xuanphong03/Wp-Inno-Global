<?php

/**
 * API Theme - Main Entry Point
 *
 * Uses Composer PSR-4 autoloading for App namespace.
 * All initialization code is in bootstrap.php.
 */

// Load Composer autoloader
$vendorAutoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($vendorAutoload)) {
    require_once $vendorAutoload;
}
// Load routes
require_once __DIR__ . '/routes/api.php';
// Load bootstrap (theme initialization)
require_once __DIR__ . '/bootstrap.php';

add_filter('big_image_size_threshold', '__return_false');


add_action('pmxi_saved_post', 'ks_import_post_images', 10, 3);

function ks_import_post_images($post_id, $xml, $is_update)
{
    static $running = false;

    if ($running) {
        return;
    }

    $running = true;

    $post_type = get_post_type($post_id);

    if (!in_array($post_type, ['post', 'page', 'project'])) {
        return;
    }

    $content = get_post_field('post_content', $post_id);

    if (!$content) {
        return;
    }

    preg_match_all('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $content, $matches);

    if (empty($matches[1])) {
        return;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $site_host = parse_url(home_url(), PHP_URL_HOST);

    foreach ($matches[0] as $index => $img_tag) {

        $src = $matches[1][$index];

        $attach_id = false;

        /*
        =============================
        BASE64 IMAGE
        =============================
        */

        if (str_starts_with($src, 'data:image')) {

            if (!preg_match('/^data:image\/(\w+);base64,/', $src, $type)) {
                continue;
            }

            $image_type = strtolower($type[1]);

            $data = substr($src, strpos($src, ',') + 1);
            $data = base64_decode($data);

            if (!$data) {
                continue;
            }

            $hash = md5($data);
            $filename = 'import-' . $hash . '.' . $image_type;

            $attach_id = ks_find_attachment_by_hash($hash);

            if (!$attach_id) {

                $upload = wp_upload_bits($filename, null, $data);

                if (!empty($upload['error'])) {
                    continue;
                }

                $attachment = [
                    'post_mime_type' => 'image/' . $image_type,
                    'post_title'     => $filename,
                    'post_status'    => 'inherit',
                    'post_parent'    => $post_id
                ];

                $attach_id = wp_insert_attachment(
                    $attachment,
                    $upload['file'],
                    $post_id
                );

                if (is_wp_error($attach_id)) {
                    continue;
                }

                $meta = wp_generate_attachment_metadata(
                    $attach_id,
                    $upload['file']
                );

                wp_update_attachment_metadata($attach_id, $meta);

                update_post_meta($attach_id, '_image_md5', $hash);
            }
        }

        /*
        =============================
        REMOTE IMAGE
        =============================
        */ elseif (preg_match('#^(?:https?:)?//#', $src)) {

            $host = parse_url($src, PHP_URL_HOST);

            if ($host === $site_host) {

                $filename = basename(parse_url($src, PHP_URL_PATH));

                $attach_id = ks_find_attachment_by_filename($filename);
            } else {

                // Build unique filename from path: /images/2024/Giam_sat/1.jpg -> 2024_Giam_sat_1.jpg
                $path = ltrim(parse_url($src, PHP_URL_PATH), '/');
                $path = preg_replace('#^images/#', '', $path);
                $filename = sanitize_file_name(str_replace('/', '_', $path));

                $attach_id = ks_find_attachment_by_filename($filename);

                if (!$attach_id) {

                    $tmp = download_url($src);

                    if (is_wp_error($tmp)) {
                        continue;
                    }

                    $file_array = [
                        'name'     => $filename,
                        'tmp_name' => $tmp
                    ];

                    $attach_id = media_handle_sideload(
                        $file_array,
                        $post_id
                    );

                    if (is_wp_error($attach_id)) {

                        @unlink($tmp);
                        continue;
                    }
                }
            }
        }

        if (!$attach_id) {
            continue;
        }

        $image_url = wp_get_attachment_url($attach_id);

        if (!$image_url) {
            continue;
        }

        $alt = get_post_meta($attach_id, '_wp_attachment_image_alt', true);

        if (!$alt) {

            $alt = pathinfo($image_url, PATHINFO_FILENAME);

            update_post_meta(
                $attach_id,
                '_wp_attachment_image_alt',
                $alt
            );
        }

        $new_img = sprintf(
            '<img src="%s" class="wp-image-%d" alt="%s" />',
            esc_url($image_url),
            $attach_id,
            esc_attr($alt)
        );

        $content = str_replace($img_tag, $new_img, $content);
    }

    remove_action('pmxi_saved_post', 'ks_import_post_images', 10);

    wp_update_post([
        'ID' => $post_id,
        'post_content' => $content
    ]);

    add_action('pmxi_saved_post', 'ks_import_post_images', 10, 3);

    $running = false;
}

/*
====================================
Find attachment by filename
====================================
*/

function ks_find_attachment_by_filename($filename)
{
    global $wpdb;

    $id = $wpdb->get_var($wpdb->prepare("
        SELECT post_id
        FROM {$wpdb->postmeta}
        WHERE meta_key = '_wp_attached_file'
        AND meta_value = %s
        LIMIT 1
    ", $filename));

    if ($id) {
        return $id;
    }

    return $wpdb->get_var($wpdb->prepare("
        SELECT post_id
        FROM {$wpdb->postmeta}
        WHERE meta_key = '_wp_attached_file'
        AND SUBSTRING_INDEX(meta_value, '/', -1) = %s
        LIMIT 1
    ", $filename));
}

/*
====================================
Find attachment by MD5
====================================
*/

function ks_find_attachment_by_hash($hash)
{
    global $wpdb;

    return $wpdb->get_var($wpdb->prepare("
        SELECT post_id
        FROM {$wpdb->postmeta}
        WHERE meta_key = '_image_md5'
        AND meta_value = %s
        LIMIT 1
    ", $hash));
}

/*
====================================
API Endpoint: Update Project Images
====================================
*/

add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/update-project-images', [
        'methods'  => 'GET',
        'callback' => 'update_project_images_callback',
        'permission_callback' => ''
    ]);
});

function update_project_images_callback($request)
{
    $args = [
        'post_type' => 'post',
        'posts_per_page' => -1,
        'post_status'    => 'any'
    ];

    $projects = get_posts($args);

    if (empty($projects)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Không tìm thấy project nào'
        ], 404);
    }

    $updated_count = 0;
    $updated_posts = [];

    foreach ($projects as $project) {
        $content = $project->post_content;
        $original_content = $content;

        // Pattern 1: img src with domain/image/ or domain/images/
        $pattern1 = '/<img([^>]*?)src=["\'](?:https?:\/\/)?([^"\'\/]*?)\/(images?)\/([^"\']+)["\']([^>]*?)>/i';

        // Pattern 2: img src with domain//images/ (double slash)
        $pattern2 = '/<img([^>]*?)src=["\'](?:https?:\/\/)?([^"\'\/]*?)\/\/(images?)\/([^"\']+)["\']([^>]*?)>/i';

        $content = preg_replace_callback($pattern2, function ($matches) {
            $before_src = $matches[1];
            $domain = $matches[2];
            $folder = $matches[3];
            $image_path = $matches[4];
            $after_src = $matches[5];

            return '<img' . $before_src . 'src="https://yuncosplay.okhub-tech.com/' . $folder . '/' . $image_path . '"' . $after_src . '>';
        }, $content);

        $content = preg_replace_callback($pattern1, function ($matches) {
            $before_src = $matches[1];
            $domain = $matches[2];
            $folder = $matches[3];
            $image_path = $matches[4];
            $after_src = $matches[5];

            return '<img' . $before_src . 'src="https://yuncosplay.okhub-tech.com/' . $folder . '/' . $image_path . '"' . $after_src . '>';
        }, $content);

        if ($content !== $original_content) {
            wp_update_post([
                'ID'           => $project->ID,
                'post_content' => $content
            ]);

            $updated_count++;
            $updated_posts[] = [
                'id'    => $project->ID,
                'title' => $project->post_title
            ];
        }
    }

    return new WP_REST_Response([
        'success'       => true,
        'message'       => "Đã cập nhật {$updated_count} project(s)",
        'updated_count' => $updated_count,
        'updated_posts' => $updated_posts
    ], 200);
}

/*
====================================
API Endpoint: Download Remote Images to Local
====================================
*/

add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/download-project-images', [
        'methods'  => 'GET',
        'callback' => 'download_project_images_callback',
        'permission_callback' => ''
    ]);
});

function download_project_images_callback($request)
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $args = [
        'post_type'  => 'post',
        'posts_per_page' => -1,
        'post_status'    => 'any'
    ];

    $projects = get_posts($args);

    if (empty($projects)) {
        return new WP_REST_Response([
            'success' => false,
            'message' => 'Không tìm thấy project nào'
        ], 404);
    }

    $updated_count = 0;
    $updated_posts = [];
    $errors = [];

    foreach ($projects as $project) {
        $content = $project->post_content;
        $original_content = $content;

        preg_match_all('/<img[^>]+src=["\']https:\/\/yuncosplay\.okhub-tech\.com\/([^"\']+)["\'][^>]*>/i', $content, $matches);

        if (empty($matches[0])) {
            continue;
        }

        $post_updated = false;

        foreach ($matches[0] as $index => $img_tag) {
            $remote_url = 'https://yuncosplay.okhub-tech.com/' . $matches[1][$index];
            $filename = basename(parse_url($remote_url, PHP_URL_PATH));
            $filename = sanitize_file_name($filename);

            if (!$filename) {
                continue;
            }

            $attach_id = ks_find_attachment_by_filename($filename);

            if (!$attach_id) {
                $tmp = download_url($remote_url);

                if (is_wp_error($tmp)) {
                    $errors[] = [
                        'post_id' => $project->ID,
                        'url' => $remote_url,
                        'error' => $tmp->get_error_message()
                    ];
                    continue;
                }

                $file_array = [
                    'name'     => $filename,
                    'tmp_name' => $tmp
                ];

                $attach_id = media_handle_sideload($file_array, $project->ID);

                if (is_wp_error($attach_id)) {
                    @unlink($tmp);
                    $errors[] = [
                        'post_id' => $project->ID,
                        'url' => $remote_url,
                        'error' => $attach_id->get_error_message()
                    ];
                    continue;
                }
            }

            $local_url = wp_get_attachment_url($attach_id);

            if (!$local_url) {
                continue;
            }

            $alt = get_post_meta($attach_id, '_wp_attachment_image_alt', true);
            if (!$alt) {
                $alt = pathinfo($local_url, PATHINFO_FILENAME);
                update_post_meta($attach_id, '_wp_attachment_image_alt', $alt);
            }

            $new_img = sprintf(
                '<img src="%s" class="wp-image-%d" alt="%s" />',
                esc_url($local_url),
                $attach_id,
                esc_attr($alt)
            );

            $content = str_replace($img_tag, $new_img, $content);
            $post_updated = true;
        }

        if ($post_updated && $content !== $original_content) {
            wp_update_post([
                'ID'           => $project->ID,
                'post_content' => $content
            ]);

            $updated_count++;
            $updated_posts[] = [
                'id'    => $project->ID,
                'title' => $project->post_title
            ];
        }
    }

    $response = [
        'success'       => true,
        'message'       => "Đã tải và cập nhật {$updated_count} project(s)",
        'updated_count' => $updated_count,
        'updated_posts' => $updated_posts
    ];

    if (!empty($errors)) {
        $response['errors'] = $errors;
        $response['error_count'] = count($errors);
    }

    return new WP_REST_Response($response, 200);
}

/*
====================================
API Endpoint: Set featured image from data.json
Matches posts by title, downloads feather_image,
sets as featured image (post thumbnail).
====================================
*/

// add_action('rest_api_init', function () {
//     register_rest_route('custom/v1', '/set-featured-images', [
//         'methods'             => 'GET',
//         'callback'            => 'set_featured_images_callback',
//         'permission_callback' => '__return_true',
//     ]);
// });

function set_featured_images_callback()
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $json_path = get_stylesheet_directory() . '/data.json';

    if (!file_exists($json_path)) {
        return new WP_REST_Response([
            'success' => false,
            'error'   => 'data.json not found. Run /fetch-news first.',
        ], 404);
    }

    $items = json_decode(file_get_contents($json_path), true);

    if (!is_array($items)) {
        return new WP_REST_Response([
            'success' => false,
            'error'   => 'Invalid data.json',
        ], 500);
    }

    $results = [];

    foreach ($items as $item) {
        $title = trim($item['title'] ?? '');
        $image_url = trim($item['feather_image'] ?? '');

        if (!$title || !$image_url) {
            continue;
        }

        // Find post by exact title
        $query = new WP_Query([
            'post_type'      => ['post'],
            'title'          => $title,
            'post_status'    => 'any',
            'posts_per_page' => 1,
        ]);
        $post = $query->have_posts() ? $query->posts[0] : null;

        if (!$post) {
            $results[] = [
                'title'  => $title,
                'status' => 'not_found',
            ];
            continue;
        }

        // Skip if already has featured image
        if (has_post_thumbnail($post->ID)) {
            $results[] = [
                'title'  => $title,
                'id'     => $post->ID,
                'status' => 'already_has_thumbnail',
            ];
            continue;
        }

        // Download image
        $filename = sanitize_file_name(basename(parse_url($image_url, PHP_URL_PATH)));

        if (!$filename) {
            continue;
        }

        // Check if already in media
        $attach_id = ks_find_attachment_by_filename($filename);

        if (!$attach_id) {
            $tmp = download_url($image_url, 30);

            if (is_wp_error($tmp)) {
                $results[] = [
                    'title'  => $title,
                    'id'     => $post->ID,
                    'status' => 'download_error',
                    'error'  => $tmp->get_error_message(),
                ];
                continue;
            }

            $file_array = [
                'name'     => $filename,
                'tmp_name' => $tmp,
            ];

            $attach_id = media_handle_sideload($file_array, $post->ID);

            if (is_wp_error($attach_id)) {
                @unlink($tmp);
                $results[] = [
                    'title'  => $title,
                    'id'     => $post->ID,
                    'status' => 'sideload_error',
                    'error'  => $attach_id->get_error_message(),
                ];
                continue;
            }
        }

        set_post_thumbnail($post->ID, $attach_id);

        $results[] = [
            'title'     => $title,
            'id'        => $post->ID,
            'status'    => 'updated',
            'attach_id' => $attach_id,
        ];
    }

    $updated = count(array_filter($results, fn($r) => $r['status'] === 'updated'));
    $skipped = count(array_filter($results, fn($r) => $r['status'] === 'already_has_thumbnail'));
    $not_found = count(array_filter($results, fn($r) => $r['status'] === 'not_found'));
    $err_count = count(array_filter($results, fn($r) => str_contains($r['status'], 'error')));

    return new WP_REST_Response([
        'success'   => true,
        'updated'   => $updated,
        'skipped'   => $skipped,
        'not_found' => $not_found,
        'errors'    => $err_count,
        'details'   => $results,
    ], 200);
}

/*
====================================
API Endpoint: Re-import localhost images
Downloads images still pointing to localhost:8080
and replaces them with local media library URLs.
====================================
*/

add_action('rest_api_init', function () {
    register_rest_route('custom/v1', '/reimport-localhost-images', [
        'methods'  => 'GET',
        'callback' => 'reimport_localhost_images_callback',
        'permission_callback' => '__return_true',
    ]);
});

function reimport_localhost_images_callback($request)
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $projects = get_posts([
        'post_type'      => ['post'],
        'posts_per_page' => -1,
        'post_status'    => 'any',
    ]);

    $updated_count = 0;
    $updated_posts = [];
    $errors = [];

    foreach ($projects as $project) {
        $content = $project->post_content;
        $original_content = $content;

        // Match img tags with localhost:8080 src
        preg_match_all(
            '/<img[^>]+src=["\']http:\/\/localhost:8080\/([^"\']+)["\'][^>]*>/i',
            $content,
            $matches
        );

        if (empty($matches[0])) {
            continue;
        }

        foreach ($matches[0] as $index => $img_tag) {
            $remote_path = $matches[1][$index];
            $remote_url = 'https://yuncosplay.okhub-tech.com/' . $remote_path;

            // Build unique filename: images/2024/Giam_sat/1.jpg -> 2024_Giam_sat_1.jpg
            $clean_path = preg_replace('#^images/#', '', $remote_path);
            $filename = sanitize_file_name(str_replace('/', '_', $clean_path));

            if (!$filename) {
                continue;
            }

            $attach_id = ks_find_attachment_by_filename($filename);

            if (!$attach_id) {
                // download_url() blocks localhost, so fetch manually
                $response = wp_remote_get($remote_url, ['timeout' => 30, 'sslverify' => false]);

                if (is_wp_error($response)) {
                    $errors[] = [
                        'post_id' => $project->ID,
                        'url'     => $remote_url,
                        'error'   => $response->get_error_message(),
                    ];
                    continue;
                }

                $code = wp_remote_retrieve_response_code($response);
                if ($code !== 200) {
                    $errors[] = [
                        'post_id' => $project->ID,
                        'url'     => $remote_url,
                        'error'   => "HTTP {$code}",
                    ];
                    continue;
                }

                $body = wp_remote_retrieve_body($response);
                $tmp = wp_tempnam($filename);
                file_put_contents($tmp, $body);

                $file_array = [
                    'name'     => $filename,
                    'tmp_name' => $tmp,
                ];

                $attach_id = media_handle_sideload($file_array, $project->ID);

                if (is_wp_error($attach_id)) {
                    @unlink($tmp);
                    $errors[] = [
                        'post_id' => $project->ID,
                        'url'     => $remote_url,
                        'error'   => $attach_id->get_error_message(),
                    ];
                    continue;
                }
            }

            $local_url = wp_get_attachment_url($attach_id);
            if (!$local_url) {
                continue;
            }

            $alt = get_post_meta($attach_id, '_wp_attachment_image_alt', true);
            if (!$alt) {
                $alt = pathinfo($local_url, PATHINFO_FILENAME);
                update_post_meta($attach_id, '_wp_attachment_image_alt', $alt);
            }

            $new_img = sprintf(
                '<img src="%s" class="wp-image-%d" alt="%s" />',
                esc_url($local_url),
                $attach_id,
                esc_attr($alt)
            );

            $content = str_replace($img_tag, $new_img, $content);
        }

        if ($content !== $original_content) {
            wp_update_post([
                'ID'           => $project->ID,
                'post_content' => $content,
            ]);

            $updated_count++;
            $updated_posts[] = [
                'id'    => $project->ID,
                'title' => $project->post_title,
            ];
        }
    }

    $response = [
        'success'       => true,
        'message'       => "Đã import lại ảnh cho {$updated_count} bài viết",
        'updated_count' => $updated_count,
        'updated_posts' => $updated_posts,
    ];

    if (!empty($errors)) {
        $response['errors'] = $errors;
        $response['error_count'] = count($errors);
    }

    return new WP_REST_Response($response, 200);
}