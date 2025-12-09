<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class APLA_Admin {

    private static $instance = null;
    private $option_key = 'apla_settings';

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', [ $this, 'menu' ] );
        add_action( 'admin_post_apla_run_audit', [ $this, 'handle_run' ] );
        add_action( 'admin_post_apla_export_csv', [ $this, 'handle_export' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
    }

    public function menu() {
        add_management_page(
            'AP Link Audit',
            'AP Link Audit',
            'manage_options',
            'ap-link-audit',
            [ $this, 'page' ]
        );
    }

    public function register_settings() {
        register_setting( 'apla_settings_group', $this->option_key );

        add_settings_section(
            'apla_section',
            'Audit Settings',
            '__return_false',
            'apla_settings_page'
        );

        add_settings_field(
            'exclude_post_types',
            'Post types to scan',
            [ $this, 'field_post_types' ],
            'apla_settings_page',
            'apla_section'
        );

        add_settings_field(
            'exclude_categories',
            'Exclude categories (posts)',
            [ $this, 'field_categories' ],
            'apla_settings_page',
            'apla_section'
        );
    }

    public function get_settings() {
        $defaults = [
            'post_types' => [ 'post', 'page' ],
            'exclude_categories' => [],
        ];
        $saved = get_option( $this->option_key, [] );
        $out = wp_parse_args( is_array($saved) ? $saved : [], $defaults );

        // Free UX: show fields, but lock meaningfully in Free by limiting effect
        // Pro will fully unlock via filters + UI messaging.
        return $out;
    }

    public function field_post_types() {
        $settings = $this->get_settings();
        $all = get_post_types( [ 'public' => true ], 'objects' );

        echo '<div style="max-width:520px">';
        foreach ( $all as $pt ) {
            $checked = in_array( $pt->name, (array) $settings['post_types'], true ) ? 'checked' : '';
            printf(
                '<label style="display:block;margin:4px 0;"><input type="checkbox" name="%s[post_types][]" value="%s" %s> %s</label>',
                esc_attr( $this->option_key ),
                esc_attr( $pt->name ),
                $checked,
                esc_html( $pt->labels->singular_name )
            );
        }
        echo '</div>';

        if ( ! APLA_Plugin::is_pro() ) {
            echo '<p class="description">Free supports standard post types. Pro adds advanced exclusions and rules.</p>';
        }
    }

    public function field_categories() {
        $settings = $this->get_settings();
        $cats = get_categories( [ 'hide_empty' => false ] );

        echo '<div style="max-width:520px; max-height:160px; overflow:auto; border:1px solid #ddd; padding:8px;">';
        foreach ( $cats as $cat ) {
            $checked = in_array( (int) $cat->term_id, array_map('intval', (array) $settings['exclude_categories'] ), true ) ? 'checked' : '';
            printf(
                '<label style="display:block;margin:4px 0;"><input type="checkbox" name="%s[exclude_categories][]" value="%d" %s> %s</label>',
                esc_attr( $this->option_key ),
                (int) $cat->term_id,
                $checked,
                esc_html( $cat->name )
            );
        }
        echo '</div>';

        if ( ! APLA_Plugin::is_pro() ) {
            echo '<p class="description">Category exclusions are fully unlocked in Pro.</p>';
        }
    }

    public function page() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $audit = get_transient( 'apla_last_audit' );

        echo '<div class="wrap">';
        echo '<h1>AP Link Audit</h1>';
        echo '<p>Find orphan and underlinked content across your site.</p>';

        // Run Audit button
        echo '<form method="post" action="' . esc_url( admin_url('admin-post.php') ) . '">';
        echo '<input type="hidden" name="action" value="apla_run_audit">';
        wp_nonce_field( 'apla_run_audit' );
        submit_button( 'Run Audit', 'primary', 'submit', false );
        echo '</form>';

        if ( $audit && is_array( $audit ) ) {
            $this->render_results( $audit );
        } else {
            echo '<hr /><p>No audit has been run yet.</p>';
        }

        echo '<hr />';
        echo '<h2>Settings</h2>';
        echo '<form method="post" action="options.php">';
        settings_fields( 'apla_settings_group' );
        do_settings_sections( 'apla_settings_page' );
        submit_button( 'Save Settings' );
        echo '</form>';

        if ( ! APLA_Plugin::is_pro() ) {
            $this->render_upsell();
        }

        echo '</div>';
    }

    private function render_results( $audit ) {
        $posts_scanned = (int) ($audit['posts_scanned'] ?? 0);
        $orphan_count  = is_array($audit['orphan_ids'] ?? null) ? count($audit['orphan_ids']) : 0;
        $low_count     = is_array($audit['low_ids'] ?? null) ? count($audit['low_ids']) : 0;

        echo '<hr />';
        echo '<h2>Overview</h2>';
        echo '<ul style="list-style:disc;padding-left:18px;">';
        echo '<li><strong>Posts scanned:</strong> ' . esc_html( $posts_scanned ) . '</li>';
        echo '<li><strong>Orphan content:</strong> ' . esc_html( $orphan_count ) . '</li>';
        echo '<li><strong>Low inbound (1–2):</strong> ' . esc_html( $low_count ) . '</li>';
        echo '</ul>';

        // Priority list (limited in Free)
        $priority = (array) ($audit['priority'] ?? []);
        $limit = APLA_Plugin::priority_limit();
        $show = array_slice( $priority, 0, max(0, $limit) );

        echo '<h2>Priority Fix List</h2>';
        if ( empty( $show ) ) {
            echo '<p>Nothing flagged yet.</p>';
        } else {
            echo '<table class="widefat striped">';
            echo '<thead><tr>';
            echo '<th>Issue</th><th>Title</th><th>Type</th><th>Inbound</th><th>Date</th><th>Open</th>';
            echo '</tr></thead><tbody>';

            foreach ( $show as $row ) {
                $issue_label = ($row['issue'] === 'orphan') ? 'Orphan' : 'Low inbound';
                echo '<tr>';
                echo '<td><strong>' . esc_html( $issue_label ) . '</strong></td>';
                echo '<td>' . esc_html( $row['title'] ) . '</td>';
                echo '<td>' . esc_html( $row['type'] ) . '</td>';
                echo '<td>' . esc_html( (int) $row['inbound'] ) . '</td>';
                echo '<td>' . esc_html( $row['date'] ) . '</td>';
                echo '<td><a class="button" href="' . esc_url( get_edit_post_link( (int)$row['post_id'] ) ) . '">Edit</a></td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        }

        if ( ! APLA_Plugin::is_pro() && count($priority) > $limit ) {
            echo '<p><em>Showing top ' . esc_html($limit) . '. Pro unlocks the full fix list.</em></p>';
        }

        // Export button
        echo '<h3>Export</h3>';
        echo '<form method="post" action="' . esc_url( admin_url('admin-post.php') ) . '">';
        echo '<input type="hidden" name="action" value="apla_export_csv">';
        wp_nonce_field( 'apla_export_csv' );
        submit_button( 'Export CSV', 'secondary', 'submit', false );
        echo '</form>';

        if ( ! APLA_Plugin::is_pro() ) {
            echo '<p class="description">Free export is limited to top ' . esc_html( APLA_Plugin::export_limit() ) . ' rows.</p>';
        }
    }

    private function render_upsell() {
        echo '<div style="margin-top:24px; padding:16px; border:1px solid #ccd0d4; background:#fff;">';
        echo '<h2>Upgrade to AP Link Audit Pro</h2>';
        echo '<ul style="list-style:disc;padding-left:18px;">';
        echo '<li>Unlimited priority fix list</li>';
        echo '<li>Unlimited CSV exports</li>';
        echo '<li>Advanced exclusions</li>';
        echo '<li>Future features: clustering & smart link suggestions</li>';
        echo '</ul>';
        echo '<p><strong>Add your Pro purchase link here when live.</strong></p>';
        echo '</div>';
    }

    public function handle_run() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die('Unauthorized');
        check_admin_referer( 'apla_run_audit' );

        $settings = $this->get_settings();

        // In Free, keep exclusions visible but lightly constrained.
        $args = [
            'post_types' => (array) ($settings['post_types'] ?? [ 'post', 'page' ]),
            'exclude_categories' => APLA_Plugin::is_pro() ? (array) ($settings['exclude_categories'] ?? []) : [],
        ];

        $audit = APLA_Audit::run( $args );
        set_transient( 'apla_last_audit', $audit, HOUR_IN_SECONDS );

        wp_safe_redirect( admin_url( 'tools.php?page=ap-link-audit' ) );
        exit;
    }

    public function handle_export() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die('Unauthorized');
        check_admin_referer( 'apla_export_csv' );

        $audit = get_transient( 'apla_last_audit' );
        if ( ! $audit || ! is_array( $audit ) ) {
            wp_safe_redirect( admin_url( 'tools.php?page=ap-link-audit' ) );
            exit;
        }

        $rows = (array) ($audit['priority'] ?? []);
        $limit = APLA_Plugin::export_limit();
        if ( ! APLA_Plugin::is_pro() ) {
            $rows = array_slice( $rows, 0, max(0, $limit) );
        }

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=ap-link-audit.csv' );

        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, [ 'issue', 'title', 'type', 'inbound', 'date', 'url' ] );

        foreach ( $rows as $r ) {
            fputcsv( $out, [
                $r['issue'] ?? '',
                $r['title'] ?? '',
                $r['type'] ?? '',
                (int) ($r['inbound'] ?? 0),
                $r['date'] ?? '',
                $r['url'] ?? '',
            ] );
        }
        fclose( $out );
        exit;
    }
}
