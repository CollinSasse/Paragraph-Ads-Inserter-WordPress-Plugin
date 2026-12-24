<?php
/**
 * Plugin Name: Paragraph Ads Inserter
 * Plugin URI:  https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/
 * Description: Inserts ads between paragraphs in your WordPress website
 * Author:      Collin Sasse
 * Author URI:  https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/
 * Version:     1.0.1
 * Requires at least: 5.2
 * Requires PHP: 7.0
 * License:     GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: paragraph-ads-inserter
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
            esc_html__('Paragraph Ads', 'paragraph-ads-inserter'),
            esc_html__('Paragraph Ads', 'paragraph-ads-inserter'),
            'manage_options',
            'paragraph-ads-inserter',
            [__CLASS__, 'render_settings_page']
        );
    }

    public static function admin_init() {
        register_setting(
            'pai_settings_group',
            self::OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
                'show_in_rest'      => false,
            ]
        );

        add_settings_section(
            'pai_main_section',
            esc_html__('Ad Insertion Settings', 'paragraph-ads-inserter'),
            function () {
                echo '<p>' . esc_html__('Configure where ads show, who sees them, the ad HTML, and which paragraph numbers to insert after.', 'paragraph-ads-inserter') . '</p>';
            },
            'paragraph-ads-inserter'
        );

        add_settings_field(
            'pai_where',
            esc_html__('Where to show ads', 'paragraph-ads-inserter'),
            [__CLASS__, 'field_where'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );

        add_settings_field(
            'pai_roles',
            esc_html__('Show ads to user groups', 'paragraph-ads-inserter'),
            [__CLASS__, 'field_roles'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );

        add_settings_field(
            'pai_ad_code',
            esc_html__('Ad HTML code', 'paragraph-ads-inserter'),
            [__CLASS__, 'field_ad_code'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );

        add_settings_field(
            'pai_paragraphs',
            esc_html__('Insert after paragraph numbers', 'paragraph-ads-inserter'),
            [__CLASS__, 'field_paragraphs'],
            'paragraph-ads-inserter',
            'pai_main_section'
        );
    }

    public static function sanitize_settings($input): array {
        $current = self::get_settings();

        // Nothing usable submitted: keep what is already saved.
        if (!is_array($input)) return $current;

        $out = self::defaults();

        // Where
        $out['show_posts'] = !empty($input['show_posts']) ? 1 : 0;
        $out['show_pages'] = !empty($input['show_pages']) ? 1 : 0;

        // Roles (only ones registered on this site)
        $submitted_roles = isset($input['roles']) && is_array($input['roles']) ? $input['roles'] : [];
        $submitted_roles = array_map('strval', array_filter($submitted_roles, 'is_scalar'));
        $known_roles     = array_map('strval', array_keys(wp_roles()->roles));
        $out['roles']    = array_values(array_intersect($known_roles, $submitted_roles));

        // Guests
        $out['guests'] = !empty($input['guests']) ? 1 : 0;

        // Paragraph list, normalized to "2,5,9"
        if (isset($input['paragraphs'])) {
            $paragraphs = is_scalar($input['paragraphs']) ? (string)$input['paragraphs'] : '';
            $out['paragraphs'] = implode(',', self::parse_paragraph_targets($paragraphs));
        }

        // Ad code. The Settings API has already unslashed this value.
        $ad_code = isset($input['ad_code']) && is_scalar($input['ad_code']) ? (string)$input['ad_code'] : '';

        if (current_user_can('unfiltered_html')) {
            $out['ad_code'] = $ad_code;
        } elseif (self::normalize_code($ad_code) === self::normalize_code($current['ad_code'])) {
            // Unchanged, so saving other settings leaves the existing code alone.
            $out['ad_code'] = $current['ad_code'];
        } else {
            $out['ad_code'] = wp_kses_post($ad_code);
        }

        return $out;
    }

    /**
     * Browsers change line endings and drop a leading newline in textareas,
     * so ignore those differences when comparing code.
     */
    private static function normalize_code(string $code): string {
        return trim(str_replace(["\r\n", "\r"], "\n", $code));
    }

    private static function get_settings(): array {
        $s = get_option(self::OPTION, []);
        if (!is_array($s)) $s = [];

        $defaults = self::defaults();
        $s = array_merge($defaults, array_intersect_key($s, $defaults));

        $s['roles']      = is_array($s['roles']) ? $s['roles'] : [];
        $s['ad_code']    = is_scalar($s['ad_code']) ? (string)$s['ad_code'] : '';
        $s['paragraphs'] = is_scalar($s['paragraphs']) ? (string)$s['paragraphs'] : '';

        return $s;
    }

    public static function field_where() {
        $s = self::get_settings();

        echo '<label style="display:block; margin-bottom:8px;">';
        echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[show_posts]" value="1" '.checked(!empty($s['show_posts']), true, false).'> ';
        echo esc_html__('Posts (single post view)', 'paragraph-ads-inserter');
        echo '</label>';

        echo '<label style="display:block; margin-bottom:8px;">';
        echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[show_pages]" value="1" '.checked(!empty($s['show_pages']), true, false).'> ';
        echo esc_html__('Pages (single page view)', 'paragraph-ads-inserter');
        echo '</label>';

        echo '<p class="description">' . esc_html__('If both are unchecked, ads will not show anywhere.', 'paragraph-ads-inserter') . '</p>';
    }

    public static function field_roles() {
        $s = self::get_settings();

        echo '<label style="display:block; margin-bottom:10px;">';
        echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[guests]" value="1" '.checked(!empty($s['guests']), true, false).'> ';
        echo esc_html__('Logged-out visitors (guests)', 'paragraph-ads-inserter');
        echo '</label>';

        $wp_roles = wp_roles();
        $roles = $wp_roles ? $wp_roles->roles : [];

        if (empty($roles)) {
            echo '<em>' . esc_html__('No roles found.', 'paragraph-ads-inserter') . '</em>';
            return;
        }

        echo '<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:6px 16px; max-width:900px;">';
        foreach ($roles as $slug => $role) {
            $slug = (string)$slug;
            echo '<label style="display:block;">';
            echo '<input type="checkbox" name="'.esc_attr(self::OPTION).'[roles][]" value="'.esc_attr($slug).'" '.checked(in_array($slug, $s['roles'], true), true, false).'> ';
            echo esc_html(translate_user_role($role['name'])).' <span style="opacity:.7;">('.esc_html($slug).')</span>';
            echo '</label>';
        }
        echo '</div>';

        echo '<p class="description" style="margin-top:10px;">' . esc_html__('If none are checked (and guests is off), ads will not display.', 'paragraph-ads-inserter') . '</p>';
    }

    public static function field_ad_code() {
        $s = self::get_settings();
        echo '<textarea name="'.esc_attr(self::OPTION).'[ad_code]" rows="10" style="width:100%; max-width:900px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">'
            . esc_textarea($s['ad_code']) .
            '</textarea>';
        echo '<p class="description">' . esc_html__('Paste your ad HTML here (e.g., AdSense script, affiliate widget). It will be inserted as-is.', 'paragraph-ads-inserter') . '</p>';
        if (!current_user_can('unfiltered_html')) {
            echo '<p class="description">' . esc_html__('Your account can only save basic HTML here. Scripts and similar tags are removed if you change this code.', 'paragraph-ads-inserter') . '</p>';
        }
    }

    public static function field_paragraphs() {
        $s = self::get_settings();
        echo '<input type="text" name="'.esc_attr(self::OPTION).'[paragraphs]" value="'.esc_attr($s['paragraphs']).'" style="width:100%; max-width:420px;" placeholder="2,5,9" />';
        echo '<p class="description">';
        printf(
            /* translators: 1: example list of paragraph numbers, 2: example paragraph markup */
            esc_html__('Comma-separated list of paragraph numbers to insert AFTER (e.g., %1$s). Paragraph #1 is the first %2$s in the post content.', 'paragraph-ads-inserter'),
            '<code>2,5,9</code>',
            '<code>&lt;p&gt;...&lt;/p&gt;</code>'
        );
        echo '</p>';
    }

    public static function render_settings_page() {
        if (!current_user_can('manage_options')) return;

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Paragraph Ads', 'paragraph-ads-inserter') . '</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields('pai_settings_group');
        do_settings_sections('paragraph-ads-inserter');
        submit_button(__('Save Settings', 'paragraph-ads-inserter'));
        echo '</form>';

        $link = '<a href="' . esc_url('https://collinsasse.com/wordpress-plugins/paragraph-ads-inserter-wordpress-plugin/') . '">';
        echo '<p style="margin-top:4em;"><big>';
        printf(
            /* translators: 1: opening link tag, 2: closing link tag */
            esc_html__('If you are using this plugin, please consider %1$sbuying me a coffee as a thank-you%2$s. Also, this plugin does not auto-update, please %1$scheck my website%2$s every now and then for updates, fixes, and changes.', 'paragraph-ads-inserter'),
            $link, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above with esc_url().
            '</a>'
        );
        echo '</big></p>';

        echo '</div>';
    }

    private static function should_show_ads_to_viewer(array $settings): bool {
        if (!is_user_logged_in()) {
            return !empty($settings['guests']);
        }

        $user = wp_get_current_user();
        if (!$user || empty($user->roles)) return false;

        $allowed = $settings['roles'];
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

    private static function is_requested_content(): bool {
        // Skip auto-generated excerpts
        if (doing_filter('get_the_excerpt')) return false;

        // Skip other posts rendered on the same page (e.g., related posts)
        if (get_the_ID() !== get_queried_object_id()) return false;

        // Skip the password form
        return !post_password_required();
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
        if (!self::is_requested_content()) return $content;
        if (!self::should_show_ads_to_viewer($s)) return $content;

        $ad_code = trim($s['ad_code']);
        if ($ad_code === '') return $content;

        // Avoid double-injection
        if (strpos($content, '<!--PAI_AD_MARKER-->') !== false) return $content;

        $targets = self::parse_paragraph_targets($s['paragraphs']);
        if (empty($targets)) return $content;

        // Must have paragraphs
        if (stripos($content, '</p>') === false) return $content;

        $target_lookup = array_fill_keys($targets, true);

        $ad_wrapper = function(int $pnum) use ($ad_code) {
            return "\n<!--PAI_AD_MARKER-->\n" .
                '<div class="pai-ad pai-ad-after-p' . (int)$pnum . '" aria-label="' . esc_attr__('Advertisement', 'paragraph-ads-inserter') . '">' .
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
