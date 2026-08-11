<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CF7AZ_Logger {

    const TABLE        = 'cf7az_v4_logs';
    const SCHEMA_VER   = '4.1';
    const SCHEMA_OPT   = 'cf7az_db_version';

    /* ── Table creation / upgrade ───────────────────────── */

    public static function create_table() {
        global $wpdb;
        $t  = $wpdb->prefix . self::TABLE;
        $cs = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "
            CREATE TABLE IF NOT EXISTS {$t} (
                id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                source      VARCHAR(40)     NOT NULL DEFAULT '',
                status      VARCHAR(20)     NOT NULL DEFAULT 'pending',
                http_code   SMALLINT        NOT NULL DEFAULT 0,
                webhook_url VARCHAR(500)    NOT NULL DEFAULT '',
                az_response TEXT,
                wp_error    VARCHAR(500)    NOT NULL DEFAULT '',
                payload     LONGTEXT,
                created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_status (status),
                KEY idx_date   (created_at)
            ) {$cs};
        " );
        update_option( self::SCHEMA_OPT, self::SCHEMA_VER );
    }

    /**
     * Ensure the table exists on every page load — catches the case
     * where the plugin was updated without deactivate/reactivate.
     */
    public static function ensure_table() {
        if ( get_option( self::SCHEMA_OPT ) === self::SCHEMA_VER ) return;
        self::create_table();
    }

    /* ── Write a log entry ──────────────────────────────── */

    /**
     * Always writes — regardless of the enable_logging setting —
     * because we need at least one entry to show the user the table works.
     * The setting only controls whether *form submissions* are logged;
     * test sends are always logged.
     *
     * @param string $source       Form ID or 'TEST'
     * @param string $status       'success' | 'error' | 'skipped'
     * @param int    $http_code    HTTP response code (0 = network/wp error)
     * @param string $webhook_url
     * @param string $az_response  Response body snippet or error message
     * @param array  $payload      Data that was sent
     * @param string $wp_error     WP_Error message if applicable
     */
    public static function write(
        string $source,
        string $status,
        int    $http_code,
        string $webhook_url,
        string $az_response,
        array  $payload  = [],
        string $wp_error = ''
    ) {
        // For real form submissions (not TEST), respect the logging toggle
        if ( $source !== 'TEST' && '1' !== CF7AZ_Settings::get( 'enable_logging' ) ) {
            return;
        }

        // Auto-create table if missing (handles plugin update without reactivation)
        self::ensure_table();

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $inserted = $wpdb->insert(
            $table,
            [
                'source'      => sanitize_text_field( substr( $source, 0, 40 ) ),
                'status'      => sanitize_text_field( $status ),
                'http_code'   => $http_code,
                'webhook_url' => sanitize_text_field( substr( $webhook_url, 0, 500 ) ),
                'az_response' => sanitize_text_field( substr( $az_response, 0, 500 ) ),
                'wp_error'    => sanitize_text_field( substr( $wp_error, 0, 500 ) ),
                'payload'     => wp_json_encode( $payload ),
            ],
            [ '%s', '%s', '%d', '%s', '%s', '%s', '%s' ]
        );

        // If insert failed, log to PHP error log as last resort
        if ( $inserted === false ) {
            error_log( '[CF7AZ] DB insert failed: ' . $wpdb->last_error );
            error_log( '[CF7AZ] Last query: ' . $wpdb->last_query );
        }
    }

    /* ── Read logs ──────────────────────────────────────── */

    public static function all( int $limit = 80 ): array {
        self::ensure_table();
        global $wpdb;
        $t = $wpdb->prefix . self::TABLE;

        $results = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM `{$t}` ORDER BY created_at DESC LIMIT %d", $limit )
        );

        // Return empty array (never null) so the view never crashes
        return is_array( $results ) ? $results : [];
    }

    /* ── DB diagnostics (shown in Logs tab) ─────────────── */

    public static function diagnostics(): array {
        global $wpdb;
        self::ensure_table();
        $t = $wpdb->prefix . self::TABLE;

        $table_exists = (bool) $wpdb->get_var(
            $wpdb->prepare( "SHOW TABLES LIKE %s", $t )
        );

        $row_count = $table_exists
            ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" )
            : 0;

        return [
            'table'      => $t,
            'exists'     => $table_exists,
            'row_count'  => $row_count,
            'last_error' => $wpdb->last_error,
            'schema_ver' => get_option( self::SCHEMA_OPT, 'not set' ),
        ];
    }

    /* ── Clear ──────────────────────────────────────────── */

    public static function clear() {
        global $wpdb;
        $wpdb->query( 'TRUNCATE TABLE `' . $wpdb->prefix . self::TABLE . '`' );
    }
}
