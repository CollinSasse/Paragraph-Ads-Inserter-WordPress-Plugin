<?php
/**
 * Plugin Name: Paragraph Ads Inserter
 * Plugin URI:  https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/
 * Description: Inserts ads between paragraphs in your WordPress website
 * Author:      Collin Sasse
 * Author URI:  https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/
 * Version:     1.0.0
 * Requires at least: 5.2
 * Update URI:  https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/
 */


if (!defined('ABSPATH')) exit;

final class Paragraph_Ads_Inserter {
    const OPTION = 'pai_settings';

    public static function init() {
        register_activation_hook(__FILE__, [__CLASS__, 'activate']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_init', [__CLASS__, 'admin_init']);
        add_filter('the_content', [__CLASS__, 'inject_ads'], 12);
    }

    public static function activate() {
        if (get_option(self::OPTION) === false) {
            add_option(self::OPTION, self::defaults());
        } else {
            // Merge new defaults on upgrade
            $existing = get_option(self::OPTION, []);
            if (!is_array($existing)) $existing = [];
            update_option(self::OPTION, array_merge(self::defaults(), $existing));
        }
    }

    private static function defaults(): array {
        return [
            'roles'      => [],    // array of role slugs
            'guests'     => 1,     // show to logged-out visitors
            'ad_code'    => '',    // raw ad html
            'paragraphs' => '2',   // comma-separated list
            'show_posts' => 1,     // show on single posts
            'show_pages' => 1,     // show on single pages
        ];
    }

    public static function admin_menu() {
        add_options_page(
            'Paragraph Ads',
            'Paragraph Ads',
            'manage_options',
            'paragraph-ads-inserter',
            [__CLASS__, 'render_settings_page']
        );
    }

    public static function admin_init() {
        register_setting(
            'pai_settings_group',
            self::OPTION,
            ['sanitize_callback' => [__CLASS__, 'sanitize_settings']]
        );

        add_settings_section(
            'pai_main_section',
            'Ad Insertion Settings',
            function () {
                echo '<p>Configure where ads show, who sees them, the ad HTML, and which paragraph numbers to insert after.</p>';
            },
            'paragraph-ads-inserter'
        );

        add_settings_field(
            'pai_where',
            'Where to show ads',
            [__CLASS__, 'field_where'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );

        add_settings_field(
            'pai_roles',
            'Show ads to user groups',
            [__CLASS__, 'field_roles'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );

        add_settings_field(
            'pai_ad_code',
            'Ad HTML code',
            [__CLASS__, 'field_ad_code'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );

        add_settings_field(
            'pai_paragraphs',
            'Insert after paragraph numbers',
            [__CLASS__, 'field_paragraphs'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );
    }

    public static function sanitize_settings($input): array {
        $defaults = self::defaults();
        $out = is_array($input) ? array_merge($defaults, $input) : $defaults;

        // Where
        $out['show_posts'] = !empty($input['show_posts']) ? 1 : 0;
        $out['show_pages'] = !empty($input['show_pages']) ? 1 : 0;

        // Roles
        $out['roles'] = [];
        if (!empty($input['roles']) && is_array($input['roles'])) {
            foreach ($input['roles'] as $role) {
                $out['roles'][] = sanitize_key($role);
            }
            $out['roles'] = array_values(array_unique($out['roles']));
        }

        // Guests
        $out['guests'] = !empty($input['guests']) ? 1 : 0;

        // Paragraph list
        $out['paragraphs'] = isset($input['paragraphs']) ? trim((string)$input['paragraphs']) : $defaults['paragraphs'];

        // Ad code: allow raw HTML for users with unfiltered_html, otherwise KSES it.
        $raw = isset($input['ad_code']) ? (string)$input['ad_code'] : '';
        $raw = wp_unslash($raw);

        if (current_user_can('unfiltered_html')) {
            $out['ad_code'] = $raw;
        } else {
            $out['ad_code'] = wp_kses_post($raw);
        }

        return $out;
    }

    private static function get_settings(): array {
        $s = get_option(self::OPTION, []);
        if (!is_array($s)) $s = [];
        return array_merge(self::defaults(), $s);
    }

    public static function field_where() {
        $s = self::get_settings();
        $posts_checked = !empty($s['show_posts']) ? 'checked' : '';
        $pages_checked = !empty($s['show_pages']) ? 'checked' : '';

        echo '<label style="display:block; margin-bottom:8px;">';
        echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[show_posts]" value="1" '.$posts_checked.'> ';
        echo 'Posts (single post view)';
        echo '</label>';

        echo '<label style="display:block; margin-bottom:8px;">';
        echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[show_pages]" value="1" '.$pages_checked.'> ';
        echo 'Pages (single page view)';
        echo '</label>';

        echo '<p class="description">If both are unchecked, ads will not show anywhere.</p>';
    }

    public static function field_roles() {
        $s = self::get_settings();

        $guests_checked = !empty($s['guests']) ? 'checked' : '';
        echo '<label style="display:block; margin-bottom:10px;">';
        echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[guests]" value="1" '.$guests_checked.'> ';
        echo 'Logged-out visitors (guests)';
        echo '</label>';

        $wp_roles = wp_roles();
        $roles = $wp_roles ? $wp_roles->roles : [];

        if (empty($roles)) {
            echo '<em>No roles found.</em>';
            return;
        }

        echo '<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:6px 16px; max-width:900px;">';
        foreach ($roles as $slug => $role) {
            $checked = in_array($slug, (array)$s['roles'], true) ? 'checked' : '';
            echo '<label style="display:block;">';
            echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[roles][]" value="'.esc_attr($slug).'" '.$checked.'> ';
            echo esc_html($role['name']).' <span style="opacity:.7;">('.esc_html($slug).')</span>';
            echo '</label>';
        }
        echo '</div>';

        echo '<p class="description" style="margin-top:10px;">If none are checked (and guests is off), ads will not display.</p>';
    }

    public static function field_ad_code() {
        $s = self::get_settings();
        echo '<textarea name="'.esc_attr(self::OPTION).'[ad_code]" rows="10" style="width:100%; max-width:900px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">'
            . esc_textarea($s['ad_code']) .
            '</textarea>';
        echo '<p class="description">Paste your ad HTML here (e.g., AdSense script, affiliate widget). It will be inserted as-is.</p>';
    }

    public static function field_paragraphs() {
        $s = self::get_settings();
        echo '<input type="text" name="'.esc_attr(self::OPTION).'[paragraphs]" value="'.esc_attr($s['paragraphs']).'" style="width:100%; max-width:420px;" placeholder="2,5,9" />';
        echo '<p class="description">Comma-separated list of paragraph numbers to insert AFTER (e.g., <code>2,5,9</code>). Paragraph #1 is the first <code>&lt;p&gt;...&lt;/p&gt;</code> in the post content.</p>';
    }

    public static function render_settings_page() {
        if (!current_user_can('manage_options')) return;

        echo '<div class="wrap">';
        echo '<h1>Paragraph Ads</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields('pai_settings_group');
        do_settings_sections('paragraph-ads-inserter');
        submit_button('Save Settings');
        echo '</form>';
        echo '</div>';
        
        $help = 'https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/';


		echo '<br><br><br><br><big>If you are using this plugin, please consider <a href="' . esc_url($help) . '">buying me a coffee as a thank-you</a>. Also, this plugin does not auto-update, please <a href="' . esc_url($help) . '">check my website</a> every now and then for updates, fixes, and changes.</big>';
	
    }

    private static function should_show_ads_to_viewer(array $settings): bool {
        if (!is_user_logged_in()) {
            return !empty($settings['guests']);
        }

        $user = wp_get_current_user();
        if (!$user || empty($user->roles)) return false;

        $allowed = (array)$settings['roles'];
        foreach ($user->roles as $r) {
            if (in_array($r, $allowed, true)) return true;
        }
        return false;
    }

    private static function should_show_ads_on_this_request(array $settings): bool {
        // Only front-end content
        if (is_admin() || is_feed() || is_preview()) return false;

        // Only singular views (single post/page). (Change if you want ads in archives too.)
        if (!is_singular()) return false;

        // Post/Page targeting
        if (is_singular('post') && !empty($settings['show_posts'])) return true;
        if (is_singular('page') && !empty($settings['show_pages'])) return true;

        return false;
    }

    private static function parse_paragraph_targets(string $raw): array {
        $raw = trim($raw);
        if ($raw === '') return [];

        $parts = preg_split('/[^0-9]+/', $raw);
        $nums = [];
        foreach ($parts as $p) {
            if ($p === '') continue;
            $n = (int)$p;
            if ($n > 0) $nums[] = $n;
        }
        $nums = array_values(array_unique($nums));
        sort($nums);
        return $nums;
    }

    public static function inject_ads($content) {
        if (!is_string($content) || $content === '') return $content;

        $s = self::get_settings();

        if (!self::should_show_ads_on_this_request($s)) return $content;
        if (!self::should_show_ads_to_viewer($s)) return $content;

        $ad_code = trim((string)$s['ad_code']);
        if ($ad_code === '') return $content;

        // Avoid double-injection
        if (strpos($content, '<!--PAI_AD_MARKER-->') !== false) return $content;

        $targets = self::parse_paragraph_targets((string)$s['paragraphs']);
        if (empty($targets)) return $content;

        // Must have paragraphs
        if (stripos($content, '</p>') === false) return $content;

        $target_lookup = array_fill_keys($targets, true);

        $ad_wrapper = function(int $pnum) use ($ad_code) {
            return "\n<!--PAI_AD_MARKER-->\n" .
                '<div class="pai-ad pai-ad-after-p' . (int)$pnum . '" aria-label="Advertisement">' .
                $ad_code .
                "</div>\n";
        };

        // Split content and keep </p> tokens
        $chunks = preg_split('/(<\/p>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!$chunks || count($chunks) < 2) return $content;

        $out = '';
        $pcount = 0;

        for ($i = 0; $i < count($chunks); $i++) {
            $out .= $chunks[$i];

            if (preg_match('/<\/p>/i', $chunks[$i])) {
                $pcount++;
                if (isset($target_lookup[$pcount])) {
                    $out .= $ad_wrapper($pcount);
                }
            }
        }

        return $out;
    }
}

Paragraph_Ads_Inserter::init();
