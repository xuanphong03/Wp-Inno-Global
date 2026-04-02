<?php

namespace App\Core\Base;

use App\Core\Exceptions\NotFoundException;

abstract class BaseService
{
    /**
     * Get pagination meta information
     *
     * @param \WP_Query $query
     * @param array $args
     * @return array
     */
    protected function getPaginationMeta(\WP_Query $query, array $args): array
    {
        return [
            'total' => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
            'current_page' => (int) ($args['paged'] ?? 1),
            'per_page' => (int) ($args['posts_per_page'] ?? 10),
        ];
    }

    /**
     * Format post data for response
     *
     * @param \WP_Post $post
     * @param array $additionalFields
     * @return array
     */
    protected function formatPostData(\WP_Post $post, array $additionalFields = []): array
    {
        $featuredImageId = get_post_thumbnail_id($post->ID);
        $featuredImage = false;
        if ($featuredImageId && function_exists('acf_get_attachment')) {
            $featuredImage = acf_get_attachment($featuredImageId);
            if (is_array($featuredImage) && isset($featuredImage['sizes'])) {
                unset($featuredImage['sizes']);
            }
        }

        $data = [
            'id' => $post->ID,
            'title' => $post->post_title,
            'slug' => $post->post_name,
//             'content' => $post->post_content,
          	'content' => apply_filters('the_content', $post->post_content),
            'excerpt' => $post->post_excerpt,
            'status' => $post->post_status,
            'type' => $post->post_type,
            'date' => $post->post_date,
            'modified' => $post->post_modified,
            'author' => (int) $post->post_author,
            'featured_image' => $featuredImage,
        ];

        return array_merge($data, $additionalFields);
    }

    /**
     * Find post by ID or throw exception
     *
     * @param int $id
     * @param string $post_type
     * @return \WP_Post
     * @throws NotFoundException
     */
    protected function findPostOrFail(int $id, string $post_type = 'post'): \WP_Post
    {
        $post = get_post($id);

        if (!$post || $post->post_type !== $post_type) {
            throw new NotFoundException("Post with ID {$id} not found");
        }

        return $post;
    }

    /**
     * Find post by slug or throw exception
     *
     * @param string $slug
     * @param string $post_type
     * @return \WP_Post
     * @throws NotFoundException
     */
    protected function findPostBySlugOrFail(string $slug, string $post_type = 'post'): \WP_Post
    {
        $post = get_page_by_path($slug, OBJECT, $post_type);

        if (!$post) {
            throw new NotFoundException("Post with slug '{$slug}' not found");
        }

        return $post;
    }

    /**
     * Get taxonomy terms for post
     *
     * @param int $post_id
     * @param string $taxonomy
     * @param array $fields
     * @return array
     */
    protected function getPostTerms(int $post_id, string $taxonomy, array $fields = ['id', 'name', 'slug']): array
    {
        $terms = get_the_terms($post_id, $taxonomy);

        if (!$terms || is_wp_error($terms)) {
            return [];
        }

        $result = [];
        foreach ($terms as $term) {
            $termData = [];

            if (in_array('id', $fields)) {
                $termData['id'] = $term->term_id;
            }
            if (in_array('name', $fields)) {
                $termData['name'] = $term->name;
            }
            if (in_array('slug', $fields)) {
                $termData['slug'] = $term->slug;
            }
            if (in_array('description', $fields)) {
                $termData['description'] = $term->description;
            }

            $result[] = $termData;
        }

        return $result;
    }
}
