<?php

namespace App\Services;

use App\Core\Base\BaseService;

/**
 * Service to generate static params for Next.js static generation
 */
class StaticParamsService extends BaseService
{
    /**
     * Generate static params by type
     * 
     * @param string $type Type of params to generate
     * @return array
     * @throws \Exception
     */
    public function generate(string $type): array
    {
        switch ($type) {
            case 'projects':
                return $this->generateProjectsParams();

            case 'projects-buildings':
                return $this->generateProjectsBuildingsParams();

            case 'apartments':
                return $this->generateApartmentsParams();

            case 'apartments-details':
                return $this->generateApartmentsDetailsParams();

            default:
                throw new \Exception("Unknown type: {$type}");
        }
    }

    /**
     * Generate projects params
     * Returns array of project slugs
     * 
     * @return array
     */
    private function generateProjectsParams(): array
    {
        $projects = get_terms([
            'taxonomy' => 'project',
            'hide_empty' => false,
            'parent' => 0,
        ]);

        if (is_wp_error($projects)) {
            return [];
        }

        $data = [];
        foreach ($projects as $project) {
            $data[] = $project->slug;
        }

        return $data;
    }

    /**
     * Generate projects-buildings params
     * Returns array of {project_slug, building_slug}
     * 
     * @return array
     */
    private function generateProjectsBuildingsParams(): array
    {
        $daImages = new \WP_Query([
            'post_type' => 'da_image',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'meta_key' => 'loai_mat_bang',
            'meta_value' => 'toa',
        ]);

        $data = [];

        if ($daImages->have_posts()) {
            while ($daImages->have_posts()) {
                $daImages->the_post();
                global $post;

                $rawMeta = get_post_meta($post->ID);
                $meta = $this->flattenMeta($rawMeta);
                $theTerms = get_the_terms($post->ID, 'project');

                if (is_array($theTerms) && count($theTerms) > 0) {
                    $daHotspots = $meta['_da_hotspots'] ?? [];
                    if (is_array($daHotspots)) {
                        foreach ($daHotspots as $daHotspot) {
                            if (!is_array($daHotspot)) {
                                continue;
                            }

                            // Get building slug: prefer 'slug' field, fallback to 'action-url-url' (remove leading slash), or generate from 'title'
                            $buildingSlug = null;

                            if (isset($daHotspot['slug']) && !empty($daHotspot['slug'])) {
                                $buildingSlug = trim((string) $daHotspot['slug']);
                            } elseif (isset($daHotspot['action-url-url']) && !empty($daHotspot['action-url-url'])) {
                                // Remove leading slash from action-url-url
                                $buildingSlug = trim((string) $daHotspot['action-url-url'], '/');
                            } elseif (isset($daHotspot['title']) && !empty($daHotspot['title'])) {
                                // Generate slug from title
                                $buildingSlug = sanitize_title($daHotspot['title']);
                            }

                            if ($buildingSlug) {
                                $data[] = [
                                    'project_slug' => $theTerms[0]->slug,
                                    'building_slug' => $buildingSlug,
                                ];
                            }
                        }
                    }
                }
            }
            wp_reset_postdata();
        }

        return $data;
    }

    /**
     * Generate apartments params
     * Returns array of {project_slug, building_slug, floor_slug}
     * 
     * @return array
     */
    private function generateApartmentsParams(): array
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'apartment_mapping';

        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
        if ($table_exists !== $table_name) {
            return [];
        }

        // Query all unique combinations directly from mapping table
        $mappings = $wpdb->get_results(
            "SELECT DISTINCT project, building, floor FROM {$table_name} WHERE project <> '' AND building <> '' ORDER BY project, building, floor",
            ARRAY_A
        );

        if (empty($mappings)) {
            return [];
        }

        $data = [];
        $uniqueKeys = []; // Track unique combinations
        $projectSlugCache = []; // Cache project slugs
        $buildingSlugCache = []; // Cache building slugs by project+building name

        foreach ($mappings as $mapping) {

            $projectName = isset($mapping['project']) ? trim((string) $mapping['project']) : '';
            $buildingName = isset($mapping['building']) ? trim((string) $mapping['building']) : '';
            $floorName = isset($mapping['floor']) ? trim((string) $mapping['floor']) : '';

            if (empty($projectName) || empty($buildingName)) {
                continue;
            }

            // Get project slug from project name (with cache)
            $projectSlug = '';
            if (isset($projectSlugCache[$projectName])) {
                $projectSlug = $projectSlugCache[$projectName];
            } else {
                if (!empty($projectName)) {
                    $projectTerm = get_term_by('name', $projectName, 'project');
                    if ($projectTerm && !is_wp_error($projectTerm)) {
                        $projectSlug = $projectTerm->slug;
                    } else {
                        // Fallback: try to find by slug (if name is already slug)
                        $projectTerm = get_term_by('slug', $projectName, 'project');
                        if ($projectTerm && !is_wp_error($projectTerm)) {
                            $projectSlug = $projectTerm->slug;
                        }
                    }
                }
                $projectSlugCache[$projectName] = $projectSlug;
            }

            if (empty($projectSlug)) {
                continue;
            }

            // Get building slug from building name (with cache)
            $buildingCacheKey = $projectSlug . '|' . $buildingName;
            $buildingSlug = '';
            if (isset($buildingSlugCache[$buildingCacheKey])) {
                $buildingSlug = $buildingSlugCache[$buildingCacheKey];
            } else {
                // Find da_image post with project taxonomy and loai_mat_bang = 'toa'
                $daImageArgs = [
                    'post_type' => 'da_image',
                    'tax_query' => [
                        [
                            'taxonomy' => 'project',
                            'field' => 'slug',
                            'terms' => $projectSlug,
                        ],
                    ],
                    'meta_key' => 'loai_mat_bang',
                    'meta_value' => 'toa',
                    'posts_per_page' => 1,
                    'post_status' => 'publish',
                ];
                $daImageQuery = new \WP_Query($daImageArgs);

                if ($daImageQuery->have_posts()) {
                    $daImagePost = $daImageQuery->posts[0];
                    $hotspotsRaw = get_post_meta($daImagePost->ID, '_da_hotspots_json', true);

                    if (!empty($hotspotsRaw)) {
                        $hotspots = json_decode($hotspotsRaw, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($hotspots)) {
                            // Find hotspot by title (building name)
                            foreach ($hotspots as $hotspot) {
                                if (!is_array($hotspot)) {
                                    continue;
                                }

                                $hotspotTitle = isset($hotspot['title']) ? trim((string) $hotspot['title']) : '';
                                if ($hotspotTitle === $buildingName) {
                                    // Get building slug
                                    if (isset($hotspot['slug']) && !empty($hotspot['slug'])) {
                                        $buildingSlug = trim((string) $hotspot['slug']);
                                    } elseif (isset($hotspot['action-url-url']) && !empty($hotspot['action-url-url'])) {
                                        $buildingSlug = trim((string) $hotspot['action-url-url'], '/');
                                    } else {
                                        $buildingSlug = sanitize_title($buildingName);
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }
                wp_reset_postdata();
                $buildingSlugCache[$buildingCacheKey] = $buildingSlug;
            }

            // Get floor slug (can be empty or from mapping)
            $floorSlug = '';
            if (!empty($floorName)) {
                // Try to find floor term or generate slug
                $floorSlug = sanitize_title($floorName);
            }

            // Create unique key from combination of project_slug, building_slug, floor_slug
            $uniqueKey = $projectSlug . '|' . $buildingSlug . '|' . $floorSlug;

            // Only add if this combination doesn't exist yet
            if (!isset($uniqueKeys[$uniqueKey])) {
                $uniqueKeys[$uniqueKey] = true;
                $data[] = [
                    'project_slug' => $projectSlug,
                    'building_slug' => $buildingSlug,
                    'floor_slug' => $floorSlug,
                ];
            }
        }

        return $data;
    }

    /**
     * Generate apartments-details params
     * Returns array of {project_slug, building_slug, floor_slug, apartment_number}
     * 
     * @return array
     */
    private function generateApartmentsDetailsParams(): array
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'apartment_mapping';

        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
        if ($table_exists !== $table_name) {
            return [];
        }

        // Query all unique combinations directly from mapping table
        $mappings = $wpdb->get_results(
            "SELECT DISTINCT project, building, floor, apartment_number FROM {$table_name} WHERE project <> '' AND building <> '' ORDER BY project, building, floor, apartment_number",
            ARRAY_A
        );

        if (empty($mappings)) {
            return [];
        }

        $data = [];
        $uniqueKeys = []; // Track unique combinations
        $projectSlugCache = []; // Cache project slugs
        $buildingSlugCache = []; // Cache building slugs by project+building name

        foreach ($mappings as $mapping) {
            $projectName = isset($mapping['project']) ? trim((string) $mapping['project']) : '';
            $buildingName = isset($mapping['building']) ? trim((string) $mapping['building']) : '';
            $floorName = isset($mapping['floor']) ? trim((string) $mapping['floor']) : '';
            $apartmentNumber = isset($mapping['apartment_number']) ? trim((string) $mapping['apartment_number']) : '';

            if (empty($projectName) || empty($buildingName)) {
                continue;
            }

            // Get project slug from project name (with cache)
            $projectSlug = '';
            if (isset($projectSlugCache[$projectName])) {
                $projectSlug = $projectSlugCache[$projectName];
            } else {
                if (!empty($projectName)) {
                    $projectTerm = get_term_by('name', $projectName, 'project');
                    if ($projectTerm && !is_wp_error($projectTerm)) {
                        $projectSlug = $projectTerm->slug;
                    } else {
                        // Fallback: try to find by slug (if name is already slug)
                        $projectTerm = get_term_by('slug', $projectName, 'project');
                        if ($projectTerm && !is_wp_error($projectTerm)) {
                            $projectSlug = $projectTerm->slug;
                        }
                    }
                }
                $projectSlugCache[$projectName] = $projectSlug;
            }

            if (empty($projectSlug)) {
                continue;
            }

            // Get building slug from building name (with cache)
            $buildingCacheKey = $projectSlug . '|' . $buildingName;
            $buildingSlug = '';
            if (isset($buildingSlugCache[$buildingCacheKey])) {
                $buildingSlug = $buildingSlugCache[$buildingCacheKey];
            } else {
                // Find da_image post with project taxonomy and loai_mat_bang = 'toa'
                $daImageArgs = [
                    'post_type' => 'da_image',
                    'tax_query' => [
                        [
                            'taxonomy' => 'project',
                            'field' => 'slug',
                            'terms' => $projectSlug,
                        ],
                    ],
                    'meta_key' => 'loai_mat_bang',
                    'meta_value' => 'toa',
                    'posts_per_page' => 1,
                    'post_status' => 'publish',
                ];
                $daImageQuery = new \WP_Query($daImageArgs);

                if ($daImageQuery->have_posts()) {
                    $daImagePost = $daImageQuery->posts[0];
                    $hotspotsRaw = get_post_meta($daImagePost->ID, '_da_hotspots_json', true);

                    if (!empty($hotspotsRaw)) {
                        $hotspots = json_decode($hotspotsRaw, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($hotspots)) {
                            // Find hotspot by title (building name)
                            foreach ($hotspots as $hotspot) {
                                if (!is_array($hotspot)) {
                                    continue;
                                }

                                $hotspotTitle = isset($hotspot['title']) ? trim((string) $hotspot['title']) : '';
                                if ($hotspotTitle === $buildingName) {
                                    // Get building slug
                                    if (isset($hotspot['slug']) && !empty($hotspot['slug'])) {
                                        $buildingSlug = trim((string) $hotspot['slug']);
                                    } elseif (isset($hotspot['action-url-url']) && !empty($hotspot['action-url-url'])) {
                                        $buildingSlug = trim((string) $hotspot['action-url-url'], '/');
                                    } else {
                                        $buildingSlug = sanitize_title($buildingName);
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }
                wp_reset_postdata();
                $buildingSlugCache[$buildingCacheKey] = $buildingSlug;
            }

            // Get floor slug (can be empty or from mapping)
            $floorSlug = '';
            if (!empty($floorName)) {
                // Try to find floor term or generate slug
                $floorSlug = sanitize_title($floorName);
            }

            // Create unique key from combination of project_slug, building_slug, floor_slug, apartment_number
            $uniqueKey = $projectSlug . '|' . $buildingSlug . '|' . $floorSlug . '|' . $apartmentNumber;

            // Only add if this combination doesn't exist yet
            if (!isset($uniqueKeys[$uniqueKey])) {
                $uniqueKeys[$uniqueKey] = true;
                $data[] = [
                    'project_slug' => $projectSlug,
                    'building_slug' => $buildingSlug,
                    'floor_slug' => $floorSlug,
                    'apartment_number' => $apartmentNumber,
                ];
            }
        }

        return $data;
    }

    /**
     * Flatten meta array (similar to da_api_flatten_meta)
     * 
     * @param array $rawMeta
     * @return array
     */
    private function flattenMeta(array $rawMeta): array
    {
        $out = [];

        foreach ($rawMeta as $k => $vals) {
            if (strpos($k, '_') === 0 && $k !== '_da_hotspots') {
                continue;
            }

            if ($k === '_da_hotspots_json') {
                $jsonValue = is_array($vals) && count($vals) === 1 ? $vals[0] : $vals;
                if (is_string($jsonValue)) {
                    $decoded = json_decode($jsonValue, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $out['_da_hotspots'] = $decoded;
                    }
                }
                continue;
            }

            if (is_array($vals)) {
                $out[$k] = count($vals) === 1 ? maybe_unserialize($vals[0]) : array_map('maybe_unserialize', $vals);
            } else {
                $out[$k] = maybe_unserialize($vals);
            }
        }

        return $out;
    }
}
