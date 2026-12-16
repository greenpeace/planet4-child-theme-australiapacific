<?php

/**
 * Additional code for the child theme goes in here.
 * TODO: Document each function and action within this code.
 */

require_once __DIR__ . '/inc/related-posts-filters.php';

add_action('wp_enqueue_scripts', 'enqueue_child_styles', 99);

function enqueue_child_styles() {
    $css_creation = filectime(get_stylesheet_directory() . '/style.min.css');
    wp_enqueue_style('child-style', get_stylesheet_directory_uri() . '/style.min.css', [], $css_creation);

    if (is_page_template('page-templates/scott-reef.php')) {
        $scott_reef_css = filectime(get_stylesheet_directory() . '/scott-reef.min.css');
        wp_enqueue_style('scott-reef-style', get_stylesheet_directory_uri() . '/scott-reef.min.css', ['child-style'], $scott_reef_css);

        wp_enqueue_style('splide', get_stylesheet_directory_uri() . '/js/lib/splide/splide-core.min.css', [], '4.1.4');
        wp_enqueue_script('splide', get_stylesheet_directory_uri() . '/js/lib/splide/splide.min.js', [], '4.1.4', true);

        $scott_reef_js = filectime(get_stylesheet_directory() . '/js/scott-reef.js');
        wp_enqueue_script('scott-reef', get_stylesheet_directory_uri() . '/js/scott-reef.js', ['splide'], $scott_reef_js, true);
    }
}

add_action('admin_enqueue_scripts', function () {
    $acf_input = wp_scripts()->query('acf-input');

    if ($acf_input && get_current_screen()?->is_block_editor()) {
        // ACF 5.6 replaces wp.hooks, so it must load after the editor scripts.
        $acf_input->deps[] = 'wp-edit-post';
    }
}, 100);

function gpap_is_scott_reef_editor(): bool {
    return is_admin()
        && get_current_screen()?->is_block_editor()
        && get_page_template_slug(get_post()) === 'page-templates/scott-reef.php';
}

add_action('enqueue_block_assets', function () {
    if (gpap_is_scott_reef_editor()) {
        $scott_reef_css = filectime(get_stylesheet_directory() . '/scott-reef.min.css');
        wp_enqueue_style('scott-reef-style', get_stylesheet_directory_uri() . '/scott-reef.min.css', [], $scott_reef_css);
    }
});

add_action('enqueue_block_editor_assets', function () {
    if (gpap_is_scott_reef_editor()) {
        wp_add_inline_script('wp-blocks', <<<'JS'
(() => {
  const tag = () => document.querySelector('iframe[name="editor-canvas"]')
    ?.contentDocument?.documentElement.classList.add('page-template-scott-reef');
  new MutationObserver(tag).observe(document.documentElement, {childList: true, subtree: true});
  document.addEventListener('load', tag, true);
})();
JS);
    }
});

add_filter('admin_body_class', fn($classes) => gpap_is_scott_reef_editor() ? "$classes page-template-scott-reef" : $classes);

function gpap_is_minimal_page(): bool {
    return is_page_template(['page-templates/minimal.php', 'page-templates/scott-reef.php']);
}

function register_custom_script() {
    if (is_front_page() || gpap_is_minimal_page()) {
        wp_enqueue_script('update-DOM-on-scroll', get_stylesheet_directory_uri() .  '/js/update-DOM-on-scroll.js');
    }
}

add_filter('body_class', fn($classes) => gpap_is_minimal_page() ? [...$classes, 'minimal-page'] : $classes);

add_filter('timber/context', function ($context) {
    $context['minimal_page'] = gpap_is_minimal_page();
    return $context;
});

add_filter('timber/locations', fn($paths) => $paths + ['parent' => [get_template_directory() . '/templates']]);

function fix_svg() {
  echo '<style type="text/css">
        .attachment-266x266, .thumbnail img {
             width: 100% !important;
             height: auto !important;
        }
        </style>';
}

add_action( 'admin_head', 'fix_svg' );

// Template parts theme support
function add_block_template_part_support() {
  add_theme_support( 'block-template-parts' );
}

add_action( 'after_setup_theme', 'add_block_template_part_support' );

function get_template_content($name = null){
  ob_start();
  block_template_part($name);
  return ob_get_clean();
}

add_action('wp_enqueue_scripts', 'register_custom_script');

// Allow additional Gutenberg core blocks on top of what the master theme permits.
// Uses allowed_block_types_all (replaces deprecated allowed_block_types hook).
function p4_child_theme_gpap_add_allowed_blocks( $allowed_block_types, $context ) {
    if ($allowed_block_types === true) {
        return true;
    }
    $allowed = is_array($allowed_block_types) ? $allowed_block_types : [];
    $extra = [
        'core/post-title',
        'core/post-excerpt',
        'core/post-featured-image',
        'core/post-content',
        'core/post-author',
        'core/post-date',
        'core/post-modified-date',
        'core/post-categories',
        'core/post-tags',
    ];
    return array_unique(array_merge($allowed, $extra));
}
add_filter('allowed_block_types_all', 'p4_child_theme_gpap_add_allowed_blocks', 11, 2);

// Maintenance mode: serves the page using the Maintenance template to visitors,
// while anyone who can edit posts keeps browsing the real site.
// Toggle with: wp option update gpap_maintenance_mode 1
function gpap_maintenance_page_id(): ?int {
    $pages = get_posts([
        'post_type' => 'page',
        'posts_per_page' => 1,
        'post_status' => ['publish', 'private'],
        'meta_key' => '_wp_page_template',
        'meta_value' => 'page-templates/maintenance.php',
        'fields' => 'ids',
    ]);

    return $pages[0] ?? null;
}

function gpap_maintenance_mode(): void {
    if (is_admin() || wp_doing_ajax() || !get_option('gpap_maintenance_mode')) {
        return;
    }

    if (current_user_can('edit_posts')) {
        return;
    }

    $page_id = gpap_maintenance_page_id();

    if (!$page_id || get_queried_object_id() === $page_id) {
        return;
    }

    global $wp_query, $post;

    $wp_query = new WP_Query(['page_id' => $page_id]);
    $post = get_post($page_id);
    setup_postdata($post);

    status_header(503);
    header('Retry-After: 3600');
    nocache_headers();

    include get_stylesheet_directory() . '/page-templates/maintenance.php';
    exit;
}

add_action('template_redirect', 'gpap_maintenance_mode', 0);

add_action('admin_init', 'gpap_maintenance_setting');

function gpap_maintenance_setting(): void {
    register_setting('reading', 'gpap_maintenance_mode', [
        'type' => 'boolean',
        'sanitize_callback' => fn($value) => $value ? 1 : 0,
        'default' => 0,
    ]);

    add_settings_field(
        'gpap_maintenance_mode',
        __('Maintenance mode', 'planet4-child-theme-australiapacific'),
        'gpap_maintenance_setting_field',
        'reading',
        'default'
    );
}

function gpap_maintenance_setting_field(): void {
    $page_id = gpap_maintenance_page_id();
    ?>
    <label for="gpap_maintenance_mode">
        <input
            type="checkbox"
            name="gpap_maintenance_mode"
            id="gpap_maintenance_mode"
            value="1"
            <?php checked(get_option('gpap_maintenance_mode')); ?>
            <?php disabled(!$page_id); ?>
        >
        <?php esc_html_e('Show the maintenance page to visitors', 'planet4-child-theme-australiapacific'); ?>
    </label>
    <p class="description">
        <?php if ($page_id) : ?>
            <?php
            printf(
                /* translators: %s: link to the maintenance page. */
                esc_html__('Visitors get %s with a 503 status. Anyone who can edit posts still sees the site.', 'planet4-child-theme-australiapacific'),
                '<a href="' . esc_url((string) get_permalink($page_id)) . '">' . esc_html(get_the_title($page_id)) . '</a>'
            );
            ?>
        <?php else : ?>
            <?php esc_html_e('Publish a page using the Maintenance template first.', 'planet4-child-theme-australiapacific'); ?>
        <?php endif; ?>
    </p>
    <?php
}

function gpap_maintenance_purge_cache(): void {
    global $nginx_purger;

    if (class_exists(\Cloudflare\APO\WordPress\Hooks::class)) {
        (new \Cloudflare\APO\WordPress\Hooks())->purgeCacheEverything();
    }

    if (is_object($nginx_purger) && method_exists($nginx_purger, 'purge_all')) {
        $nginx_purger->purge_all();
    }
}

add_action('add_option_gpap_maintenance_mode', 'gpap_maintenance_purge_cache');
add_action('update_option_gpap_maintenance_mode', 'gpap_maintenance_purge_cache');

add_filter('cloudflare_purge_by_url', 'gpap_purge_custom_urls');

function gpap_purge_custom_urls(array $urls): array {
    $options = get_site_option('rt_wp_nginx_helper_options', []);
    $paths = preg_split('/\R/', $options['purge_url'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
    $paths = array_filter(array_map('trim', $paths), fn($path) => $path && !str_contains($path, '*'));

    return array_merge($urls, array_values(array_map('home_url', $paths)));
}

add_action('load-settings_page_nginx', fn() => add_filter('esc_html', 'gpap_purge_field_note', 10, 2));

function gpap_purge_field_note(string $safe_text, string $text): string {
    if ($text !== "'*' will only work with redis cache server.") {
        return $safe_text;
    }

    return $safe_text . '<br>' . esc_html__('These pages are also cleared from Cloudflare when a post is published or updated, except lines with a *.', 'planet4-child-theme-australiapacific');
}
