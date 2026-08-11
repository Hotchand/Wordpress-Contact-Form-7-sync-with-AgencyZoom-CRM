<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CF7AZ_Settings {

    // Pre-fill with the provided AgencyZoom webhook URL
    const DEFAULT_WEBHOOK = 'your-agencyzoom-default-url';

    public static function defaults(): array {
        return [
            'webhook_url'        => self::DEFAULT_WEBHOOK,
            'zapier_webhook_url' => '',
            'active_endpoint'    => 'agencyzoom',  // 'agencyzoom' | 'zapier' | 'both'
            'form_webhooks'      => [],
            'enable_logging'     => '1',
            'field_map'          => [],
        ];
    }

    public static function get( string $key = '' ) {
        $opts = wp_parse_args( get_option( CF7AZ_OPT, [] ), self::defaults() );
        return $key ? ( $opts[ $key ] ?? null ) : $opts;
    }

    public static function init() {
        add_action( 'admin_menu',            [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_init',            [ __CLASS__, 'register' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
        add_action( 'wp_ajax_cf7az_test_webhook',        [ __CLASS__, 'ajax_test' ] );
        add_action( 'wp_ajax_cf7az_test_zapier_webhook', [ __CLASS__, 'ajax_test_zapier' ] );
        add_action( 'wp_ajax_cf7az_clear_logs',          [ __CLASS__, 'ajax_clear' ] );
        // Ensure DB table exists (catches plugin updates without reactivation)
        add_action( 'admin_init', [ 'CF7AZ_Logger', 'ensure_table' ] );
    }

    public static function add_menu() {
        add_options_page( 'CF7 → AgencyZoom', 'CF7 AgencyZoom', 'manage_options', 'cf7-agencyzoom', [ __CLASS__, 'page' ] );
    }

    public static function register() {
        register_setting( 'cf7az_group', CF7AZ_OPT, [ __CLASS__, 'sanitize' ] );
    }

    public static function sanitize( $in ): array {
        $out = self::defaults();

        $out['webhook_url']        = esc_url_raw( trim( $in['webhook_url']        ?? self::DEFAULT_WEBHOOK ) );
        $out['zapier_webhook_url'] = esc_url_raw( trim( $in['zapier_webhook_url'] ?? '' ) );
        $out['active_endpoint']    = in_array( $in['active_endpoint'] ?? 'agencyzoom', [ 'agencyzoom', 'zapier', 'both' ] )
                                     ? $in['active_endpoint'] : 'agencyzoom';
        $out['enable_logging'] = ! empty( $in['enable_logging'] ) ? '1' : '0';

        // Per-form webhook overrides
        $out['form_webhooks'] = [];
        if ( ! empty( $in['form_webhooks'] ) && is_array( $in['form_webhooks'] ) ) {
            foreach ( $in['form_webhooks'] as $id => $url ) {
                $u = esc_url_raw( trim( $url ) );
                if ( $u ) $out['form_webhooks'][ absint( $id ) ] = $u;
            }
        }

        // Field map
        $out['field_map'] = [];
        if ( ! empty( $in['field_map_cf7'] ) && is_array( $in['field_map_cf7'] ) ) {
            foreach ( $in['field_map_cf7'] as $i => $cf7 ) {
                $az = $in['field_map_az'][ $i ] ?? '';
                if ( $cf7 && $az ) {
                    $out['field_map'][ sanitize_text_field( $cf7 ) ] = sanitize_text_field( $az );
                }
            }
        }

        return $out;
    }

    public static function assets( $hook ) {
        if ( 'settings_page_cf7-agencyzoom' !== $hook ) return;
        wp_enqueue_style(  'cf7az-css', CF7AZ_URL . 'assets/admin.css', [], CF7AZ_VERSION );
        wp_enqueue_script( 'cf7az-js',  CF7AZ_URL . 'assets/admin.js',  [ 'jquery' ], CF7AZ_VERSION, true );
        wp_localize_script( 'cf7az-js', 'CF7AZ', [
            'nonce'    => wp_create_nonce( 'cf7az_nonce' ),
            'ajax_url' => admin_url( 'admin-ajax.php' ),
        ]);
    }

    /* ── AJAX: test webhook ─────────────────────────────── */
    public static function ajax_test() {
        check_ajax_referer( 'cf7az_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

        $url = esc_url_raw( $_POST['webhook_url'] ?? '' );
        if ( ! $url ) wp_send_json_error( 'Please enter a webhook URL first.' );

        $payload = CF7AZ_Sender::test_payload();

        // Ensure table exists BEFORE we try to write
        CF7AZ_Logger::ensure_table();

        $result = CF7AZ_Sender::post( $payload, $url );

        if ( is_wp_error( $result ) ) {
            CF7AZ_Logger::write( 'TEST', 'error', 0, $url,
                'WP network error', $payload, $result->get_error_message() );
            wp_send_json_error( 'Network error: ' . $result->get_error_message() );
        }

        $http  = $result['http_code'];
        $ok    = ( $http >= 200 && $http < 300 );
        $label = $ok ? 'success' : 'error';

        // ALWAYS write log entry — even if logging is "disabled" (TEST bypasses the toggle)
        CF7AZ_Logger::write( 'TEST', $label, $http, $url, $result['response'], $payload );

        if ( $ok ) {
            wp_send_json_success( sprintf(
                'AgencyZoom accepted the payload (HTTP %d). The Logs tab now shows this entry.',
                $http
            ));
        } else {
            wp_send_json_error( sprintf(
                'AgencyZoom returned HTTP %d — %s. Check the Logs tab for details.',
                $http, $result['response']
            ));
        }
    }

    /* ── AJAX: test Zapier webhook ─────────────────────── */
    public static function ajax_test_zapier() {
        check_ajax_referer( 'cf7az_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );

        $url = esc_url_raw( $_POST['zapier_webhook_url'] ?? '' );
        if ( ! $url ) wp_send_json_error( 'Please enter your Zapier Catch Hook URL first.' );

        $payload = CF7AZ_Sender::test_payload();
        CF7AZ_Logger::ensure_table();

        $result = CF7AZ_Sender::post( $payload, $url );

        if ( is_wp_error( $result ) ) {
            CF7AZ_Logger::write( 'TEST-ZAP', 'error', 0, $url,
                'WP network error', $payload, $result->get_error_message() );
            wp_send_json_error( 'Network error: ' . $result->get_error_message() );
        }

        $http = $result['http_code'];
        $ok   = ( $http >= 200 && $http < 300 );
        CF7AZ_Logger::write( 'TEST-ZAP', $ok ? 'success' : 'error', $http, $url, $result['response'], $payload );

        if ( $ok ) {
            wp_send_json_success( sprintf(
                "Zapier received the payload (HTTP %d)! Check your Zap Task History to see the data, then connect your AgencyZoom action.",
                $http
            ));
        } else {
            wp_send_json_error( sprintf( 'Zapier returned HTTP %d — %s', $http, $result['response'] ) );
        }
    }

    /* ── AJAX: clear logs ───────────────────────────────── */
    public static function ajax_clear() {
        check_ajax_referer( 'cf7az_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
        CF7AZ_Logger::clear();
        wp_send_json_success( 'All logs cleared.' );
    }

    /* ── Admin page ─────────────────────────────────────── */
    public static function page() {
        $opts  = self::get();
        $forms = get_posts( [ 'post_type' => 'wpcf7_contact_form', 'numberposts' => -1 ] );
        $logs  = CF7AZ_Logger::all( 80 );

        // AZ camelCase field options for the mapping dropdowns
        // EXACT AZ field names — must match the working cURL payload
        $az_fields = [
            'firstname'           => 'First Name',
            'lastname'            => 'Last Name',
            'email'               => 'Email',
            'phone'               => 'Phone',
            'otherEmail'          => 'Other Email',
            'otherPhone'          => 'Other Phone',
            'businessname'        => 'Business Name',
            'contactname'         => 'Contact Name',
            'notes'               => 'Notes / Message',
            'birthday'            => 'Birthday (MM/DD/YYYY)',
            'streetAddress'       => 'Street Address',
            'streetAddressLine2'  => 'Street Address Line 2',
            'city'                => 'City',
            'state'               => 'State',
            'zip'                 => 'ZIP',
            'country'             => 'Country',
            'maritalStatus'       => 'Marital Status',
            'currentCarrier'      => 'Current Carrier',
            'currentPremium'      => 'Current Premium',
            'expirationDate'      => 'Expiration Date (MM/DD/YYYY)',
            'propertyAddress1'    => 'Property Address 1',
            'propertyAddress2'    => 'Property Address 2',
            'propertyCity'        => 'Property City',
            'propertyState'       => 'Property State',
            'propertyZip'         => 'Property ZIP',
            'propertyCountry'     => 'Property Country',
        ];
        ?>
        <div class="wrap cf7az-wrap">

            <div class="cf7az-header">
                <h1>CF7 <span class="az-arrow">→</span> AgencyZoom <span class="ver">v<?php echo esc_html( CF7AZ_VERSION ); ?></span></h1>
                <p class="cf7az-tagline">Webhook mode — sends CF7 data directly to your AgencyZoom lead pipeline.</p>
            </div>

            <nav class="cf7az-tabs" role="tablist">
                <a class="cf7az-tab active" data-tab="webhook"  href="#" role="tab">🔗 Webhook</a>
                <a class="cf7az-tab"        data-tab="preview"  href="#" role="tab">🔍 Field Detection</a>
                <a class="cf7az-tab"        data-tab="forms"    href="#" role="tab">📋 Forms</a>
                <a class="cf7az-tab"        data-tab="fieldmap" href="#" role="tab">✏️ Field Mapping</a>
                <a class="cf7az-tab"        data-tab="logs"     href="#" role="tab">
                    📜 Logs
                    <?php if ( $logs ) : ?>
                        <span class="tab-badge"><?php echo count( $logs ); ?></span>
                    <?php endif; ?>
                </a>
            </nav>

            <form method="post" action="options.php" id="cf7az-form">
                <?php settings_fields( 'cf7az_group' ); ?>

                <!-- ══════════ WEBHOOK ══════════ -->
                <div class="cf7az-panel active" id="tab-webhook">

                    <!-- Active endpoint selector -->
                    <div class="cf7az-card">
                        <h2>Active Endpoint</h2>
                        <p class="sub">Choose where form submissions are sent. You can use AgencyZoom directly, Zapier, or both simultaneously.</p>
                        <div class="cf7az-endpoint-grid">
                            <?php foreach ( [ 'agencyzoom' => '🎯 AgencyZoom Direct', 'zapier' => '⚡ Zapier Only', 'both' => '🔀 Both (AZ + Zapier)' ] as $val => $lbl ) : ?>
                            <label class="cf7az-ep-card <?php echo ( $opts['active_endpoint'] === $val ) ? 'ep-active' : ''; ?>">
                                <input type="radio" name="<?php echo CF7AZ_OPT; ?>[active_endpoint]"
                                       value="<?php echo $val; ?>"
                                       <?php checked( $opts['active_endpoint'], $val ); ?> />
                                <?php echo $lbl; ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- AgencyZoom native webhook -->
                    <div class="cf7az-card">
                        <div class="cf7az-card-heading">
                            <h2>🎯 AgencyZoom Webhook URL</h2>
                            <span class="cf7az-how-to-get">
                                <strong>How to get:</strong>
                                AgencyZoom → Settings → Web Lead Integration → Add Integration → Webhook → copy URL
                            </span>
                        </div>
                        <div class="cf7az-url-wrap">
                            <input type="url"
                                   id="cf7az-webhook-url"
                                   name="<?php echo CF7AZ_OPT; ?>[webhook_url]"
                                   value="<?php echo esc_attr( $opts['webhook_url'] ); ?>"
                                   class="large-text"
                                   placeholder="https://api.agencyzoom.com/v1/api/lead/webhook/..." />
                            <span class="cf7az-url-status" id="url-status">
                                <?php if ( $opts['webhook_url'] ) : ?>
                                    <span class="dot dot-green"></span> Saved
                                <?php else : ?>
                                    <span class="dot dot-red"></span> Not set
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="cf7az-test-row">
                            <button type="button" id="cf7az-test-btn" class="button button-secondary">🧪 Send Test to AgencyZoom</button>
                            <span id="cf7az-test-result" class="test-result"></span>
                        </div>
                    </div>

                    <!-- Zapier webhook -->
                    <div class="cf7az-card cf7az-zapier-card">
                        <div class="cf7az-card-heading">
                            <h2>⚡ Zapier Catch Hook URL</h2>
                            <span class="cf7az-how-to-get">
                                <strong>How to get:</strong>
                                zapier.com → Create Zap → Trigger: <em>Webhooks by Zapier → Catch Hook</em> → copy the URL shown
                            </span>
                        </div>

                        <div class="cf7az-zapier-steps">
                            <div class="zap-step">
                                <span class="zap-num">1</span>
                                <span>Go to <strong>zapier.com</strong> → <em>Create Zap</em></span>
                            </div>
                            <div class="zap-step">
                                <span class="zap-num">2</span>
                                <span>Trigger: search <strong>"Webhooks by Zapier"</strong> → choose <strong>"Catch Hook"</strong> → copy the webhook URL</span>
                            </div>
                            <div class="zap-step">
                                <span class="zap-num">3</span>
                                <span>Paste that URL below, click <em>"Send Test to Zapier"</em>, then go back to Zapier and click <strong>"Test Trigger"</strong></span>
                            </div>
                            <div class="zap-step">
                                <span class="zap-num">4</span>
                                <span>Add an <strong>Action</strong>: search <strong>"AgencyZoom"</strong> → choose <strong>"Create Lead"</strong> → connect your AZ account → map the fields → Publish</span>
                            </div>
                        </div>

                        <div class="cf7az-url-wrap" style="margin-top:14px">
                            <input type="url"
                                   id="cf7az-zapier-url"
                                   name="<?php echo CF7AZ_OPT; ?>[zapier_webhook_url]"
                                   value="<?php echo esc_attr( $opts['zapier_webhook_url'] ); ?>"
                                   class="large-text"
                                   placeholder="https://hooks.zapier.com/hooks/catch/XXXXXXX/YYYYYYY/" />
                            <span class="cf7az-url-status" id="zapier-url-status">
                                <?php if ( $opts['zapier_webhook_url'] ) : ?>
                                    <span class="dot dot-green"></span> Saved
                                <?php else : ?>
                                    <span class="dot dot-red"></span> Not set
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="cf7az-test-row">
                            <button type="button" id="cf7az-test-zapier-btn" class="button button-secondary">⚡ Send Test to Zapier</button>
                            <span id="cf7az-zapier-test-result" class="test-result"></span>
                        </div>

                        <div class="cf7az-info-box" style="margin-top:14px">
                            <strong>📦 Zapier will receive this JSON:</strong>
                            <code>{ "firstName": "…", "lastName": "…", "email": "…", "phone": "…", "notes": "…", … }</code>
                            <br>In your Zap AgencyZoom action, map these fields: <code>firstName → First Name</code>, <code>email → Email</code>, etc.
                            The <strong>Field Detection</strong> tab shows exactly which fields each form will send.
                        </div>
                    </div>

                    <div class="cf7az-card">
                        <h2>Logging</h2>
                        <label class="cf7az-toggle-row">
                            <input type="checkbox"
                                   name="<?php echo CF7AZ_OPT; ?>[enable_logging]"
                                   value="1" <?php checked( '1', $opts['enable_logging'] ); ?> />
                            <span>Save every submission (including tests) to the Logs tab</span>
                        </label>
                    </div>
                </div><!-- /webhook -->

                <!-- ══════════ FIELD DETECTION PREVIEW ══════════ -->
                <div class="cf7az-panel" id="tab-preview">
                    <div class="cf7az-card">
                        <h2>🔍 Auto Field Detection — All Forms</h2>
                        <p class="sub">
                            This shows exactly how each CF7 field will be mapped to AgencyZoom when a form is submitted.
                            <strong>Green rows</strong> = mapped to an AZ field.
                            <strong>Orange rows</strong> = unknown field — value will be appended to <code>notes</code>.
                            No configuration needed — this is fully automatic.
                        </p>

                        <?php if ( empty( $forms ) ) : ?>
                            <p><em>No CF7 forms found.</em></p>
                        <?php else : ?>
                            <?php foreach ( $forms as $f ) :
                                $preview = CF7AZ_Sender::preview_form_fields( $f->ID );
                                $opts_fw = $opts['form_webhooks'][ $f->ID ] ?? '';
                                $webhook_label = $opts_fw ? $opts_fw : ( $opts['webhook_url'] ? 'Global webhook' : '⚠️ No webhook set' );
                                $mapped_count  = count( array_filter( $preview, fn($r) => ! $r['in_notes'] ) );
                                $notes_count   = count( array_filter( $preview, fn($r) =>   $r['in_notes'] ) );
                            ?>
                            <div class="cf7az-preview-form">
                                <div class="cf7az-preview-header">
                                    <div class="cf7az-preview-title">
                                        <strong><?php echo esc_html( $f->post_title ); ?></strong>
                                        <code>#<?php echo esc_html( $f->ID ); ?></code>
                                    </div>
                                    <div class="cf7az-preview-meta">
                                        <span class="az-badge badge-ok"><?php echo $mapped_count; ?> mapped</span>
                                        <?php if ( $notes_count ) : ?>
                                            <span class="az-badge badge-notes"><?php echo $notes_count; ?> → notes</span>
                                        <?php endif; ?>
                                        <span class="cf7az-webhook-label" title="<?php echo esc_attr( $opts_fw ?: $opts['webhook_url'] ); ?>">
                                            🔗 <?php echo esc_html( $webhook_label ); ?>
                                        </span>
                                    </div>
                                </div>

                                <?php if ( empty( $preview ) ) : ?>
                                    <p class="cf7az-no-fields"><em>No detectable input fields found in this form. Check the form has text/email/tel/textarea fields.</em></p>
                                <?php else : ?>
                                <table class="cf7az-preview-table widefat">
                                    <thead>
                                        <tr>
                                            <th>CF7 Field Name</th>
                                            <th>Field Type</th>
                                            <th>Required</th>
                                            <th>→ AgencyZoom Field</th>
                                            <th>How detected</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ( $preview as $row ) :
                                        $az = $row['az_field'];
                                        $az_label = $az ? ( CF7AZ_Sender::AZ_FIELDS[ $az ] ?? $az ) : null;
                                        $row_class = $row['in_notes'] ? 'row-notes' : 'row-mapped';
                                    ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td><code><?php echo esc_html( $row['cf7_field'] ); ?></code></td>
                                            <td><span class="field-type-badge"><?php echo esc_html( $row['cf7_type'] ); ?></span></td>
                                            <td><?php echo $row['required'] ? '<span class="req-yes">✱ Yes</span>' : '<span class="req-no">No</span>'; ?></td>
                                            <td>
                                                <?php if ( $az ) : ?>
                                                    <span class="az-field-tag">
                                                        <span class="az-dot">●</span>
                                                        <strong><?php echo esc_html( $az_label ); ?></strong>
                                                        <code class="az-key"><?php echo esc_html( $az ); ?></code>
                                                    </span>
                                                <?php else : ?>
                                                    <span class="notes-tag">📝 Appended to <code>notes</code></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="detect-method">
                                                <?php
                                                $field_map_cfg = $opts['field_map'] ?? [];
                                                if ( ! empty( $field_map_cfg ) && isset( $field_map_cfg[ $row['cf7_field'] ] ) ) {
                                                    echo '<span class="method-manual">Manual map</span>';
                                                } elseif ( $az ) {
                                                    echo '<span class="method-auto">Auto-detected</span>';
                                                } else {
                                                    echo '<span class="method-notes">No match → notes</span>';
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div><!-- /preview -->

                <!-- ══════════ FORMS ══════════ -->
                <div class="cf7az-panel" id="tab-forms">
                    <div class="cf7az-card">
                        <h2>Per-Form Webhook Overrides</h2>
                        <p class="sub">
                            By default all forms post to the Global Webhook URL above.
                            Set a different URL here to route a specific form to a different AgencyZoom pipeline (e.g. Auto leads vs Home leads).
                            Leave blank to use the global URL.
                        </p>

                        <?php if ( empty( $forms ) ) : ?>
                            <p class="cf7az-no-forms">⚠️ No Contact Form 7 forms found on this site.</p>
                        <?php else : ?>
                            <div class="cf7az-form-list">
                                <?php foreach ( $forms as $f ) :
                                    $saved = $opts['form_webhooks'][ $f->ID ] ?? '';
                                ?>
                                <div class="cf7az-form-item">
                                    <div class="cf7az-form-meta">
                                        <strong><?php echo esc_html( $f->post_title ); ?></strong>
                                        <code>#<?php echo esc_html( $f->ID ); ?></code>
                                        <?php if ( $saved ) : ?>
                                            <span class="cf7az-override-badge">override</span>
                                        <?php endif; ?>
                                    </div>
                                    <input type="url"
                                           name="<?php echo CF7AZ_OPT; ?>[form_webhooks][<?php echo $f->ID; ?>]"
                                           value="<?php echo esc_attr( $saved ); ?>"
                                           placeholder="Leave blank → use global webhook"
                                           class="large-text" />
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div><!-- /forms -->

                <!-- ══════════ FIELD MAP ══════════ -->
                <div class="cf7az-panel" id="tab-fieldmap">
                    <div class="cf7az-card">
                        <h2>Field Mapping</h2>
                        <p class="sub">
                            Map your CF7 field names (left) to AgencyZoom field names (right).
                            If no mapping is set, common names like <code>your-name</code>, <code>your-email</code>,
                            <code>your-phone</code>, <code>your-message</code> are detected automatically.
                            Any unmapped fields are appended to <code>notes</code>.
                        </p>

                        <div class="cf7az-map-header">
                            <span>CF7 Field Name</span>
                            <span></span>
                            <span>AgencyZoom Field</span>
                            <span></span>
                        </div>

                        <div id="cf7az-map-rows">
                            <?php
                            $map = $opts['field_map'] ?: [
                                'your-name'    => 'firstname',
                                'your-email'   => 'email',
                                'your-phone'   => 'phone',
                                'your-message' => 'notes',
                            ];
                            $idx = 0;
                            foreach ( $map as $cf7f => $azf ) {
                                self::map_row( $idx++, $cf7f, $azf, $az_fields );
                            }
                            ?>
                        </div>

                        <button type="button" id="cf7az-add-row" class="button">＋ Add Mapping Row</button>

                        <script type="text/template" id="cf7az-row-tpl">
                            <?php self::map_row( '__IDX__', '', '', $az_fields ); ?>
                        </script>
                    </div>
                </div><!-- /fieldmap -->

            </form><!-- end settings form -->

            <!-- ══════════ LOGS ══════════ -->
            <div class="cf7az-panel" id="tab-logs">

                <?php
                $diag     = CF7AZ_Logger::diagnostics();
                $table_ok = $diag['exists'];
                // Handle manual table-fix click
                if ( isset( $_GET['cf7az_fix_db'] ) && current_user_can( 'manage_options' ) ) {
                    CF7AZ_Logger::create_table();
                    $table_ok = true;
                }
                ?>

                <div class="cf7az-diag-bar <?php echo $table_ok ? 'diag-ok' : 'diag-err'; ?>">
                    <div class="diag-left">
                        <span><?php echo $table_ok ? '✅' : '❌'; ?></span>
                        <span>DB table: <code><?php echo esc_html( $diag['table'] ); ?></code>
                        — <?php echo $table_ok ? '<strong>exists</strong>' : '<strong style="color:#dc2626">MISSING</strong>'; ?>
                        &nbsp;·&nbsp; Rows: <strong><?php echo esc_html( $diag['row_count'] ); ?></strong>
                        &nbsp;·&nbsp; Schema: <strong><?php echo esc_html( $diag['schema_ver'] ); ?></strong>
                        <?php if ( $diag['last_error'] ) : ?>
                            &nbsp;·&nbsp; <span class="diag-dberr">DB error: <?php echo esc_html( $diag['last_error'] ); ?></span>
                        <?php endif; ?>
                        </span>
                    </div>
                    <?php if ( ! $table_ok ) : ?>
                        <a href="<?php echo esc_url( add_query_arg( 'cf7az_fix_db', '1', admin_url( 'options-general.php?page=cf7-agencyzoom' ) ) ); ?>"
                           class="button button-small cf7az-fix-btn">🔧 Create Table Now</a>
                    <?php endif; ?>
                </div>

                <div class="cf7az-card">
                    <div class="cf7az-logs-header">
                        <h2>Submission Logs</h2>
                        <button type="button" id="cf7az-clear-logs" class="button button-small">🗑 Clear All</button>
                    </div>

                    <?php if ( ! $table_ok ) : ?>
                        <div class="cf7az-empty-state">
                            <div class="cf7az-empty-icon">⚠️</div>
                            <p><strong>Log table is missing.</strong></p>
                            <p>Click <strong>"Create Table Now"</strong> above, then come back and send a test.</p>
                        </div>
                    <?php elseif ( empty( $logs ) ) : ?>
                        <div class="cf7az-empty-state">
                            <div class="cf7az-empty-icon">📭</div>
                            <p><strong>No log entries yet.</strong></p>
                            <p>The table exists and is ready (<?php echo esc_html( $diag['row_count'] ); ?> rows).</p>
                            <p>Go to the <a href="#" class="cf7az-tab-link" data-tab="webhook"><strong>Webhook tab</strong></a>
                               and click <em>"Send Test Lead to AgencyZoom"</em> — a log entry will appear here immediately after.</p>
                        </div>
                    <?php else : ?>
                        <div class="cf7az-log-scroll">
                        <table class="cf7az-log-table widefat">
                            <thead>
                                <tr>
                                    <th>Time (UTC)</th>
                                    <th>Source</th>
                                    <th>Result</th>
                                    <th>HTTP</th>
                                    <th>AZ Response</th>
                                    <th>WP Error</th>
                                    <th>Payload Sent</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $logs as $log ) :
                                $is_test = ( $log->source === 'TEST' );
                                $is_ok   = ( $log->status === 'success' );
                            ?>
                                <tr class="log-row-<?php echo esc_attr( $log->status ); ?>">
                                    <td class="log-time"><?php echo esc_html( $log->created_at ); ?></td>
                                    <td>
                                        <?php if ( $is_test ) : ?>
                                            <span class="az-badge badge-test">🧪 TEST</span>
                                        <?php else : ?>
                                            <span class="az-badge badge-form">Form #<?php echo esc_html( $log->source ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ( $is_ok ) : ?>
                                            <span class="az-badge badge-ok">✅ Sent</span>
                                        <?php elseif ( $log->status === 'skipped' ) : ?>
                                            <span class="az-badge badge-skip">⏭ Skipped</span>
                                        <?php else : ?>
                                            <span class="az-badge badge-err">❌ Error</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="http-code http-<?php echo $is_ok ? 'ok' : 'err'; ?>">
                                            <?php echo esc_html( $log->http_code ?: '—' ); ?>
                                        </span>
                                    </td>
                                    <td class="log-response"><?php echo esc_html( $log->az_response ); ?></td>
                                    <td class="log-response" style="color:#dc2626"><?php echo esc_html( $log->wp_error ?? '' ); ?></td>
                                    <td>
                                        <details class="log-payload">
                                            <summary>View payload</summary>
                                            <pre><?php
                                                $decoded = json_decode( $log->payload, true );
                                                echo esc_html( json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
                                            ?></pre>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div><!-- /logs -->


            <div class="cf7az-save-bar">
                <input type="submit" form="cf7az-form" class="button button-primary button-large" value="💾 Save Settings" />
                <span class="cf7az-save-note">Changes take effect immediately after saving.</span>
            </div>

        </div><!-- .cf7az-wrap -->
        <?php
    }

    private static function map_row( $i, string $cf7, string $az, array $az_fields ): void {
        ?>
        <div class="cf7az-map-row">
            <input type="text"
                   name="<?php echo CF7AZ_OPT; ?>[field_map_cf7][<?php echo $i; ?>]"
                   value="<?php echo esc_attr( $cf7 ); ?>"
                   placeholder="CF7 field name (e.g. your-email)" />
            <span class="cf7az-arrow-sm">→</span>
            <select name="<?php echo CF7AZ_OPT; ?>[field_map_az][<?php echo $i; ?>]">
                <option value="">— AgencyZoom field —</option>
                <?php foreach ( $az_fields as $k => $label ) : ?>
                    <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $az, $k ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="button button-small cf7az-del-row" title="Remove row">✕</button>
        </div>
        <?php
    }
}
