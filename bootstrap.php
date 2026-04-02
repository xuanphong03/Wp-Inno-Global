<?php

/**
 * API Theme - Bootstrap File
 *
 * Contains all initialization code for the theme.
 * This file is loaded by functions.php.
 */

use App\Core\Activator;
use App\Core\Theme;

// Environment configuration
define('API_THEME_ENV', getenv('WP_ENV') ?: (defined('WP_DEBUG') && WP_DEBUG ? 'development' : 'production'));
define('API_THEME_VERSION', '1.0.0');

// ============================================================================
// Load Hooks
// ============================================================================

require_once __DIR__ . '/hooks.php';

// ============================================================================
// Theme Core Initialization
// ============================================================================

add_action('after_setup_theme', function () {
    // Create database tables if not exist
    if (class_exists('App\Core\Activator')) {
        Activator::activate();
    }

    // Initialize theme
    if (class_exists('App\Core\Theme')) {
        new Theme();
    }
}, 1);