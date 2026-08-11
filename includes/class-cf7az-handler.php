<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CF7AZ_Handler {

    public static function init() {
        // wpcf7_mail_sent fires only on valid, non-spam submissions after CF7 sends its email
        add_action( 'wpcf7_mail_sent', [ __CLASS__, 'process' ] );
    }

    public static function process( WPCF7_ContactForm $cf7 ) {
        $submission = WPCF7_Submission::get_instance();
        if ( ! $submission ) return;

        $form_id  = (string) $cf7->id();
        $opts     = CF7AZ_Settings::get();
        $endpoint = $opts['active_endpoint'] ?? 'agencyzoom';

        // Build payload once — used for all destinations
        $payload = CF7AZ_Sender::build_payload( $submission );
        $payload = apply_filters( 'cf7az_before_send', $payload, $form_id );
        if ( false === $payload ) {
            CF7AZ_Logger::write( $form_id, 'skipped', 0, '', 'Cancelled by cf7az_before_send filter.' );
            return;
        }

        // ── Send to AgencyZoom ──────────────────────────────
        if ( in_array( $endpoint, [ 'agencyzoom', 'both' ], true ) ) {
            // Per-form override → global AZ webhook
            $az_url = $opts['form_webhooks'][ $cf7->id() ] ?? '';
            if ( ! $az_url ) $az_url = $opts['webhook_url'] ?? '';

            if ( $az_url ) {
                self::dispatch( $form_id, $payload, $az_url, 'AZ' );
            } else {
                CF7AZ_Logger::write( $form_id, 'skipped', 0, '', 'No AgencyZoom webhook URL configured.' );
            }
        }

        // ── Send to Zapier ──────────────────────────────────
        if ( in_array( $endpoint, [ 'zapier', 'both' ], true ) ) {
            $zap_url = $opts['zapier_webhook_url'] ?? '';
            if ( $zap_url ) {
                self::dispatch( $form_id, $payload, $zap_url, 'ZAP' );
            } else {
                CF7AZ_Logger::write( $form_id, 'skipped', 0, '', 'No Zapier webhook URL configured.' );
            }
        }
    }

    private static function dispatch( string $form_id, array $payload, string $url, string $tag ) {
        $result = CF7AZ_Sender::post( $payload, $url );

        if ( is_wp_error( $result ) ) {
            CF7AZ_Logger::write(
                $form_id . '-' . $tag, 'error', 0, $url,
                $result->get_error_message(), $payload, $result->get_error_message()
            );
            do_action( 'cf7az_failed', $result, $form_id, $payload );
            return;
        }

        $http   = $result['http_code'];
        $status = ( $http >= 200 && $http < 300 ) ? 'success' : 'error';
        CF7AZ_Logger::write( $form_id . '-' . $tag, $status, $http, $url, $result['response'], $payload );

        if ( $status === 'success' ) {
            do_action( 'cf7az_sent', $form_id, $payload );
        } else {
            do_action( 'cf7az_failed',
                new WP_Error( 'http_' . $http, $result['response'] ),
                $form_id, $payload
            );
        }
    }
}
