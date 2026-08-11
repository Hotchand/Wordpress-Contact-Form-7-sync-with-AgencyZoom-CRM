<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CF7AZ_Sender {

    /**
     * EXACT AgencyZoom field names (confirmed working from cURL test).
     * All lowercase unless AZ spec says otherwise (e.g. otherEmail, otherPhone).
     */
    const AZ_FIELDS = [
        // Basic contact
        'firstname'           => 'First Name',
        'lastname'            => 'Last Name',
        'email'               => 'Email',
        'phone'               => 'Phone',
        'otherEmail'          => 'Other Email',
        'otherPhone'          => 'Other Phone',
        'notes'               => 'Notes / Message',
        'birthday'            => 'Birthday (MM/DD/YYYY)',
        // Business
        'businessname'        => 'Business Name',
        'contactname'         => 'Contact Name',
        // Address
        'streetAddress'       => 'Street Address',
        'streetAddressLine2'  => 'Street Address Line 2',
        'city'                => 'City',
        'state'               => 'State',
        'zip'                 => 'ZIP',
        'country'             => 'Country',
        // Property
        'propertyAddress1'    => 'Property Address 1',
        'propertyAddress2'    => 'Property Address 2',
        'propertyCity'        => 'Property City',
        'propertyState'       => 'Property State',
        'propertyZip'         => 'Property ZIP',
        'propertyCountry'     => 'Property Country',
        // Insurance
        'currentCarrier'      => 'Current Carrier',
        'currentPremium'      => 'Current Premium',
        'expirationDate'      => 'Expiration Date (MM/DD/YYYY)',
        'maritalStatus'       => 'Marital Status',
    ];

    /**
     * Auto-detection map.
     * Key   = normalised CF7 field name (lowercase, spaces/_  → hyphens).
     * Value = exact AZ field name.
     */
    const AUTO_MAP = [
        // ── First name ─────────────────────────────────────
        'firstname'         => 'firstname',
        'first-name'        => 'firstname',
        'your-name'         => 'firstname',
        'name'              => 'firstname',
        'full-name'         => 'firstname',
        'fullname'          => 'firstname',
        'given-name'        => 'firstname',
        'contact-name'      => 'firstname',
        'first'             => 'firstname',

        // ── Last name ──────────────────────────────────────
        'lastname'          => 'lastname',
        'last-name'         => 'lastname',
        'last'              => 'lastname',
        'surname'           => 'lastname',
        'family-name'       => 'lastname',

        // ── Email ──────────────────────────────────────────
        'email'             => 'email',
        'your-email'        => 'email',
        'e-mail'            => 'email',
        'email-address'     => 'email',
        'mail'              => 'email',

        // ── Other email ────────────────────────────────────
        'other-email'       => 'otherEmail',
        'otheremail'        => 'otherEmail',
        'email-2'           => 'otherEmail',
        'second-email'      => 'otherEmail',
        'alternate-email'   => 'otherEmail',

        // ── Phone ──────────────────────────────────────────
        'phone'             => 'phone',
        'your-phone'        => 'phone',
        'phone-number'      => 'phone',
        'phonenumber'       => 'phone',
        'telephone'         => 'phone',
        'tel'               => 'phone',
        'mobile'            => 'phone',
        'cell'              => 'phone',
        'contact-number'    => 'phone',
        'contact-phone'     => 'phone',

        // ── Other phone ────────────────────────────────────
        'other-phone'       => 'otherPhone',
        'otherphone'        => 'otherPhone',
        'phone-2'           => 'otherPhone',
        'second-phone'      => 'otherPhone',
        'alternate-phone'   => 'otherPhone',

        // ── Notes / message ────────────────────────────────
        'notes'             => 'notes',
        'note'              => 'notes',
        'message'           => 'notes',
        'your-message'      => 'notes',
        'comments'          => 'notes',
        'comment'           => 'notes',
        'enquiry'           => 'notes',
        'inquiry'           => 'notes',
        'question'          => 'notes',
        'details'           => 'notes',
        'description'       => 'notes',

        // ── Birthday ───────────────────────────────────────
        'birthday'          => 'birthday',
        'dob'               => 'birthday',
        'date-of-birth'     => 'birthday',
        'birth-date'        => 'birthday',
        'birthdate'         => 'birthday',

        // ── Business ───────────────────────────────────────
        'businessname'      => 'businessname',
        'business-name'     => 'businessname',
        'business'          => 'businessname',
        'company'           => 'businessname',
        'company-name'      => 'businessname',
        'companyname'       => 'businessname',
        'organisation'      => 'businessname',
        'organization'      => 'businessname',
        'employer'          => 'businessname',

        'contactname'       => 'contactname',
        'contact-name'      => 'contactname',

        // ── Street address ─────────────────────────────────
        'streetaddress'     => 'streetAddress',
        'street-address'    => 'streetAddress',
        'address'           => 'streetAddress',
        'address-1'         => 'streetAddress',
        'address1'          => 'streetAddress',
        'street'            => 'streetAddress',
        'street-line-1'     => 'streetAddress',
        'addr'              => 'streetAddress',

        'streetaddressline2' => 'streetAddressLine2',
        'address-2'          => 'streetAddressLine2',
        'address2'           => 'streetAddressLine2',
        'street-line-2'      => 'streetAddressLine2',
        'apt'                => 'streetAddressLine2',
        'suite'              => 'streetAddressLine2',

        // ── City / state / zip / country ───────────────────
        'city'              => 'city',
        'town'              => 'city',
        'suburb'            => 'city',
        'state'             => 'state',
        'province'          => 'state',
        'region'            => 'state',
        'zip'               => 'zip',
        'zipcode'           => 'zip',
        'zip-code'          => 'zip',
        'postcode'          => 'zip',
        'postal-code'       => 'zip',
        'postal'            => 'zip',
        'country'           => 'country',

        // ── Insurance fields ───────────────────────────────
        'currentcarrier'    => 'currentCarrier',
        'current-carrier'   => 'currentCarrier',
        'carrier'           => 'currentCarrier',
        'insurance-carrier' => 'currentCarrier',

        'currentpremium'    => 'currentPremium',
        'current-premium'   => 'currentPremium',
        'premium'           => 'currentPremium',

        'expirationdate'    => 'expirationDate',
        'expiration-date'   => 'expirationDate',
        'expiry'            => 'expirationDate',
        'expiry-date'       => 'expirationDate',
        'policy-expiry'     => 'expirationDate',

        'maritalstatus'     => 'maritalStatus',
        'marital-status'    => 'maritalStatus',
        'marital'           => 'maritalStatus',

        // ── Property fields ────────────────────────────────
        'propertyaddress1'  => 'propertyAddress1',
        'property-address'  => 'propertyAddress1',
        'property-address-1'=> 'propertyAddress1',
        'propertyaddress2'  => 'propertyAddress2',
        'property-address-2'=> 'propertyAddress2',
        'propertycity'      => 'propertyCity',
        'property-city'     => 'propertyCity',
        'propertystate'     => 'propertyState',
        'property-state'    => 'propertyState',
        'propertyzip'       => 'propertyZip',
        'property-zip'      => 'propertyZip',
        'propertycountry'   => 'propertyCountry',
        'property-country'  => 'propertyCountry',
    ];

    /* ── Detect AZ field for a CF7 key ──────────────────── */

    public static function detect_az_field( string $cf7_key ): ?string {
        $norm = strtolower( trim( str_replace( [ ' ', '_' ], '-', $cf7_key ) ) );

        // 1. Exact normalised match
        if ( isset( self::AUTO_MAP[ $norm ] ) ) {
            return self::AUTO_MAP[ $norm ];
        }

        // 2. Match without hyphens (e.g. "streetaddress" == "street-address")
        $flat = str_replace( '-', '', $norm );
        foreach ( self::AUTO_MAP as $key => $az ) {
            if ( str_replace( '-', '', $key ) === $flat ) {
                return $az;
            }
        }

        // 3. Keyword substring scan
        $keywords = [
            'email'      => 'email',
            'phone'      => 'phone',
            'mobile'     => 'phone',
            'tel'        => 'phone',
            'firstname'  => 'firstname',
            'first'      => 'firstname',
            'given'      => 'firstname',
            'lastname'   => 'lastname',
            'last'       => 'lastname',
            'surname'    => 'lastname',
            'fullname'   => 'firstname',
            'name'       => 'firstname',
            'message'    => 'notes',
            'comment'    => 'notes',
            'note'       => 'notes',
            'enquiry'    => 'notes',
            'street'     => 'streetAddress',
            'address'    => 'streetAddress',
            'city'       => 'city',
            'state'      => 'state',
            'zip'        => 'zip',
            'postal'     => 'zip',
            'country'    => 'country',
            'company'    => 'businessname',
            'business'   => 'businessname',
            'birthday'   => 'birthday',
            'carrier'    => 'currentCarrier',
            'premium'    => 'currentPremium',
            'expir'      => 'expirationDate',
            'marital'    => 'maritalStatus',
        ];

        foreach ( $keywords as $kw => $az ) {
            if ( str_contains( $flat, $kw ) ) {
                return $az;
            }
        }

        return null;
    }

    /* ── Preview form fields (used in admin UI) ─────────── */

    public static function preview_form_fields( int $form_id ): array {
        $form = WPCF7_ContactForm::get_instance( $form_id );
        if ( ! $form ) return [];

        $manager = WPCF7_FormTagsManager::get_instance();
        $tags    = $manager->scan( $form->prop( 'form' ) );
        $opts    = CF7AZ_Settings::get();
        $map     = $opts['field_map'] ?? [];
        $result  = [];

        $input_types = [
            'text', 'text*', 'email', 'email*', 'tel', 'tel*',
            'number', 'number*', 'textarea', 'textarea*',
            'select', 'select*', 'checkbox', 'checkbox*',
            'radio', 'radio*', 'url', 'url*', 'date', 'date*',
        ];

        foreach ( $tags as $tag ) {
            if ( ! in_array( $tag->type, $input_types, true ) ) continue;
            if ( ! $tag->name ) continue;

            $cf7_key  = $tag->name;
            $az_field = ! empty( $map )
                ? ( $map[ $cf7_key ] ?? null )
                : self::detect_az_field( $cf7_key );

            $result[] = [
                'cf7_field' => $cf7_key,
                'cf7_type'  => rtrim( $tag->type, '*' ),
                'required'  => str_ends_with( $tag->type, '*' ),
                'az_field'  => $az_field,
                'in_notes'  => ( $az_field === null ),
            ];
        }

        return $result;
    }

    /* ── Build payload from CF7 submission ──────────────── */

    public static function build_payload( WPCF7_Submission $submission ): array {
        $opts      = CF7AZ_Settings::get();
        $field_map = $opts['field_map'] ?? [];
        $posted    = $submission->get_posted_data();
        $payload   = [];
        $extras    = [];

        foreach ( $posted as $key => $value ) {
            if ( str_starts_with( $key, '_' ) ) continue;

            $v = is_array( $value )
                ? implode( ', ', array_filter( array_map( 'sanitize_text_field', $value ) ) )
                : sanitize_text_field( $value );

            if ( $v === '' ) continue;

            $az_field = ! empty( $field_map )
                ? ( $field_map[ $key ] ?? null )
                : self::detect_az_field( $key );

            if ( $az_field ) {
                // Append if AZ field already has a value (e.g. two "notes" boxes)
                if ( isset( $payload[ $az_field ] ) ) {
                    $payload[ $az_field ] .= "\n" . $v;
                } else {
                    $payload[ $az_field ] = $v;
                }
            } else {
                $label    = ucwords( str_replace( [ '-', '_' ], ' ', $key ) );
                $extras[] = $label . ': ' . $v;
            }
        }

        // Append unknown fields to notes
        if ( $extras ) {
            $block = implode( "\n", $extras );
            $payload['notes'] = isset( $payload['notes'] )
                ? $payload['notes'] . "\n\n" . $block
                : $block;
        }

        // Split "First Last" → firstname + lastname if only one name field submitted
        if ( ! empty( $payload['firstname'] ) && empty( $payload['lastname'] ) ) {
            $parts = explode( ' ', trim( $payload['firstname'] ), 2 );
            $payload['firstname'] = $parts[0];
            if ( ! empty( $parts[1] ) ) {
                $payload['lastname'] = $parts[1];
            }
        }

        // Remove empty values
        $payload = array_filter( $payload, fn( $v ) => trim( (string) $v ) !== '' );

        return apply_filters( 'cf7az_payload', $payload, $submission );
    }

    /* ── POST to webhook (mirrors working cURL code) ────── */

    /**
     * Uses wp_remote_post with a real browser User-Agent —
     * identical to what the working cURL snippet sends.
     */
    public static function post( array $payload, string $url ) {

        $response = wp_remote_post( $url, [
            'timeout'     => 30,
            'httpversion' => '1.1',
            'sslverify'   => true,
            'headers'     => [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                // Match the User-Agent from the working cURL code exactly
                'User-Agent'   => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ],
            'body' => wp_json_encode( $payload ),
        ]);

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $http_code = (int) wp_remote_retrieve_response_code( $response );
        $body      = wp_remote_retrieve_body( $response );
        $decoded   = json_decode( $body, true );

        $az_response = $decoded['message']
            ?? ( $decoded['error']
            ?? ( ( $http_code >= 200 && $http_code < 300 ) ? 'Accepted' : ( 'HTTP ' . $http_code . ' — ' . substr( $body, 0, 150 ) ) ) );

        return [
            'http_code' => $http_code,
            'response'  => $az_response,
            'body'      => $body,
        ];
    }

    /* ── Test payload (matches AZ working example) ──────── */

    public static function test_payload(): array {
        return [
            'firstname'     => 'Test',
            'lastname'      => 'Lead',
            'email'         => 'test-lead@example.com',
            'phone'         => '(555) 010-0100',
            'businessname'  => 'Test Business',
            'streetAddress' => '123 Test Street',
            'city'          => 'Chicago',
            'state'         => 'IL',
            'zip'           => '60601',
            'country'       => 'USA',
            'notes'         => 'Test from CF7-AgencyZoom plugin v' . CF7AZ_VERSION . ' — ' . get_site_url(),
        ];
    }
}
