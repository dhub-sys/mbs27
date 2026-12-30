<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Content {
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_types' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'upload_mimes' ) );
	}

	public static function register_types(): void {
		register_post_type(
			'mbcp_company',
			array(
				'labels'       => array( 'name' => 'Εταιρείες', 'singular_name' => 'Εταιρεία' ),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'mbcp-hub',
				'supports'     => array( 'title', 'author' ),
				'map_meta_cap' => true,
			)
		);

		register_post_type(
			'mbcp_filing',
			array(
				'labels'       => array( 'name' => 'Αναρτήσεις ΓΕΜΗ', 'singular_name' => 'Ανάρτηση ΓΕΜΗ' ),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'mbcp-hub',
				'supports'     => array( 'title', 'editor', 'author' ),
				'map_meta_cap' => true,
			)
		);
	}

	public static function register_shortcodes(): void {
		add_shortcode( 'mybusiness_dashboard', array( 'MBCP_Dashboard', 'render' ) );
		add_shortcode( 'mybusiness_login', array( 'MBCP_Auth', 'login_screen' ) );
		add_shortcode( 'mb_company_field', array( __CLASS__, 'field_shortcode' ) );
		add_shortcode( 'mb_company_document', array( __CLASS__, 'document_shortcode' ) );
		add_shortcode( 'mb_company_filings', array( __CLASS__, 'filings_shortcode' ) );
		add_shortcode( 'mb_company_members', array( __CLASS__, 'members_shortcode' ) );
		add_shortcode( 'mb_company_members_list', array( __CLASS__, 'members_list_shortcode' ) );
		add_shortcode( 'mb_company_kads', array( __CLASS__, 'kads_shortcode' ) );
		add_shortcode( 'mb_company_primary_kad', array( __CLASS__, 'primary_kad_shortcode' ) );
		add_shortcode( 'mb_company_secondary_kads', array( __CLASS__, 'secondary_kads_shortcode' ) );
		add_shortcode( 'mb_company_menu', array( __CLASS__, 'menu_shortcode' ) );
		add_shortcode( 'mb_company_logo', array( __CLASS__, 'logo_shortcode' ) );
		add_shortcode( 'mb_company_socials', array( __CLASS__, 'socials_shortcode' ) );
		add_shortcode( 'mb_company_year', static fn() => esc_html( wp_date( 'Y' ) ) );
	}

	public static function upload_mimes( array $mimes ): array {
		$mimes['pdf'] = 'application/pdf';
		return $mimes;
	}

	public static function current_company_id(): int {
		return absint( $GLOBALS['mbcp_current_company_id'] ?? 0 );
	}

	public static function user_can_manage( int $company_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id || 'mbcp_company' !== get_post_type( $company_id ) ) {
			return false;
		}
		return user_can( $user_id, 'manage_options' ) || (int) get_post_field( 'post_author', $company_id ) === $user_id;
	}

	public static function allowed_fields(): array {
		return array(
			'legal_name'      => 'Επωνυμία',
			'distinctive'     => 'Διακριτικός τίτλος',
			'legal_form'      => 'Νομική μορφή',
			'gemi_number'     => 'Αριθμός ΓΕΜΗ',
			'vat_number'      => 'ΑΦΜ',
			'tax_office'      => 'ΔΟΥ',
			'founding_year'   => 'Έτος Ίδρυσης',
			'incorporation_date' => 'Ημερομηνία Σύστασης',
			'company_capital' => 'Εταιρικό Κεφάλαιο',
			'address'         => 'Έδρα / Διεύθυνση',
			'phone'           => 'Τηλέφωνο',
			'email'           => 'Email',
			'company_summary' => 'Σύντομη Περιγραφή',
			'business_object_short' => 'Αντικείμενο Επιχείρησης (Σύντομο)',
			'full_description' => 'Πλήρης Περιγραφή',
		);
	}

	public static function social_networks(): array {
		return array(
			'facebook'          => array( 'label' => 'Facebook', 'icon' => 'facebook', 'fallback' => 'f', 'placeholder' => 'https://facebook.com/company' ),
			'instagram'         => array( 'label' => 'Instagram', 'icon' => 'instagram', 'fallback' => 'ig', 'placeholder' => 'https://instagram.com/company' ),
			'linkedin'          => array( 'label' => 'LinkedIn', 'icon' => 'linkedin', 'fallback' => 'in', 'placeholder' => 'https://linkedin.com/company/…' ),
			'google_mybusiness' => array( 'label' => 'Google Business Profile', 'icon' => 'google', 'fallback' => 'G', 'placeholder' => 'https://g.page/…' ),
			'tiktok'            => array( 'label' => 'TikTok', 'icon' => 'tiktok', 'fallback' => 'tt', 'placeholder' => 'https://tiktok.com/@company' ),
			'youtube'           => array( 'label' => 'YouTube', 'icon' => 'youtube', 'fallback' => '▶', 'placeholder' => 'https://youtube.com/@company' ),
			'x'                 => array( 'label' => 'X', 'icon' => 'x', 'fallback' => 'X', 'placeholder' => 'https://x.com/company' ),
		);
	}

	public static function socials_shortcode( array $atts = array() ): string {
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$atts = shortcode_atts( array( 'class' => '', 'ratio' => '1' ), $atts, 'mb_company_socials' );
		$ratio = max( 0.5, min( 3, (float) $atts['ratio'] ) );
		$links = array();
		foreach ( self::social_networks() as $key => $network ) {
			$url = esc_url( (string) get_post_meta( $company_id, '_mbcp_social_' . $key, true ), array( 'http', 'https' ) );
			if ( ! $url ) {
				continue;
			}
			$links[] = '<li><a class="uk-icon-button mbcp-social-button mbcp-social-button--' . esc_attr( $key ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer nofollow" aria-label="' . esc_attr( $network['label'] ) . '" title="' . esc_attr( $network['label'] ) . '" uk-icon="icon: ' . esc_attr( $network['icon'] ) . '; ratio: ' . esc_attr( $ratio ) . '"><span class="mbcp-social-icon-fallback" aria-hidden="true">' . esc_html( $network['fallback'] ) . '</span></a></li>';
		}
		if ( ! $links ) {
			return '';
		}
		$extra_class = sanitize_html_class( (string) $atts['class'] );
		return '<ul class="uk-iconnav mbcp-social-links' . ( $extra_class ? ' ' . esc_attr( $extra_class ) : '' ) . '" aria-label="Social media">' . implode( '', $links ) . '</ul>';
	}

	public static function legal_form_options(): array {
		$options = array(
			'Αγροτική Εταιρική Σύμπραξη (ΑΕΣ)',
			'Αγροτικός Συνεταιρισμός (ΑΣ)',
			'Αλληλοασφαλιστικός Συνεταιρισμός',
			'Αστική Εταιρεία (άρθρο 784 ΑΚ)',
			'Αστικός Συνεταιρισμός',
			'Ατομική Επιχείρηση',
			'Αφανής Εταιρεία',
			'Ανώνυμη Εταιρεία (ΑΕ)',
			'Δικηγορική Εταιρεία',
			'Ενεργειακή Κοινότητα Πολιτών (ΕΚΠ)',
			'Ετερόρρυθμη Εταιρεία (ΕΕ)',
			'Εταιρεία Περιορισμένης Ευθύνης (ΕΠΕ)',
			'Ευρωπαϊκή Εταιρεία (SE)',
			'Ευρωπαϊκός Όμιλος Οικονομικού Σκοπού (ΕΟΟΣ)',
			'Ευρωπαϊκή Συνεταιριστική Εταιρεία (SCE)',
			'Ιδιότυπη Μεταφορική Εταιρεία (ΙΜΕ ΕΠΕ)',
			'Ιδιωτική Κεφαλαιουχική Εταιρεία (ΙΚΕ)',
			'Κοινότητα Ανανεώσιμης Ενέργειας (ΚΑΕ)',
			'Κοινωνική Συνεταιριστική Επιχείρηση (ΚοινΣΕπ)',
			'Κοινωνικός Συνεταιρισμός Περιορισμένης Ευθύνης (ΚοιΣΠΕ)',
			'Κοινωνία Αστικού Δικαίου',
			'Κοινοπραξία',
			'Μονοπρόσωπη Ανώνυμη Εταιρεία (ΜΑΕ)',
			'Μονοπρόσωπη Εταιρεία Περιορισμένης Ευθύνης (ΜΕΠΕ)',
			'Μονοπρόσωπη Ιδιωτική Κεφαλαιουχική Εταιρεία (ΜΙΚΕ)',
			'Ναυτική Εταιρεία (ΝΕ)',
			'Ναυτιλιακή Εταιρεία Πλοίων Αναψυχής (ΝΕΠΑ)',
			'Ομόρρυθμη Εταιρεία (ΟΕ)',
			'Περιορισμένης Ευθύνης Κοινωνικός Συνεταιρισμός',
			'Συνεταιρισμός',
			'Συνεταιρισμός Εργαζομένων',
			'Υποκατάστημα Αλλοδαπής Εταιρείας',
		);
		$options = array_map( 'sanitize_text_field', (array) apply_filters( 'mbcp_legal_form_options', $options ) );
		self::sort_greek_options( $options );
		return array_values( array_unique( array_filter( $options ) ) );
	}

	public static function tax_office_options(): array {
		$options = array(
			'ΔΟΥ Αγρινίου', 'ΔΟΥ Αιγάλεω', 'ΔΟΥ Αιγίου', 'ΔΟΥ Αλεξανδρούπολης', 'ΔΟΥ Αμαλιάδας', 'ΔΟΥ Αμπελοκήπων',
			'ΔΟΥ Αργοστολίου', 'ΔΟΥ Άρτας', 'ΔΟΥ Αχαρνών', 'ΔΟΥ Βέροιας', 'ΔΟΥ Βόλου', 'ΔΟΥ Γλυφάδας', 'ΔΟΥ Γρεβενών',
			'ΔΟΥ Δράμας', 'ΔΟΥ Ελευσίνας', 'ΔΟΥ Ζακύνθου', 'ΔΟΥ Ηγουμενίτσας', 'ΔΟΥ Ηλιούπολης', 'ΔΟΥ Ηρακλείου',
			'ΔΟΥ Θήβας', 'ΔΟΥ Ιωαννίνων', 'ΔΟΥ Καβάλας', 'ΔΟΥ Καλαμάτας', 'ΔΟΥ Καλλιθέας', 'ΔΟΥ Καρδίτσας',
			'ΔΟΥ Καρπενησίου', 'ΔΟΥ Καστοριάς', 'ΔΟΥ Κατερίνης', 'ΔΟΥ Κέρκυρας', 'ΔΟΥ Κηφισιάς', 'ΔΟΥ Κιλκίς',
			'ΔΟΥ Κοζάνης', 'ΔΟΥ Κομοτηνής', 'ΔΟΥ Κορίνθου', 'ΔΟΥ Κορυδαλλού', 'ΔΟΥ Κω', 'ΔΟΥ Λαμίας', 'ΔΟΥ Λάρισας',
			'ΔΟΥ Λιβαδειάς', 'ΔΟΥ Μεσολογγίου', 'ΔΟΥ Μυκόνου', 'ΔΟΥ Μυτιλήνης', 'ΔΟΥ Ναυπλίου', 'ΔΟΥ Νέας Ιωνίας',
			'ΔΟΥ Νέας Ιωνίας Θεσσαλονίκης', 'ΔΟΥ Νέας Σμύρνης', 'ΔΟΥ Ξάνθης', 'ΔΟΥ Παλλήνης', 'ΔΟΥ Πατρών', 'ΔΟΥ Πειραιά',
			'ΔΟΥ Πολυγύρου', 'ΔΟΥ Πρέβεζας', 'ΔΟΥ Πύργου', 'ΔΟΥ Ρεθύμνου', 'ΔΟΥ Ρόδου', 'ΔΟΥ Σάμου', 'ΔΟΥ Σερρών',
			'ΔΟΥ Σπάρτης', 'ΔΟΥ Σύρου', 'ΔΟΥ Τρικάλων', 'ΔΟΥ Τρίπολης', 'ΔΟΥ Φλώρινας', 'ΔΟΥ Χαλκίδας', 'ΔΟΥ Χανίων',
			'ΔΟΥ Χίου', 'Α΄ ΔΟΥ Αθηνών', 'Δ΄ ΔΟΥ Αθηνών', 'ΙΒ΄ ΔΟΥ Αθηνών', 'ΙΖ΄ ΔΟΥ Αθηνών',
			'Α΄ ΔΟΥ Θεσσαλονίκης', 'Δ΄ ΔΟΥ Θεσσαλονίκης', 'Ε΄ ΔΟΥ Θεσσαλονίκης', 'Ζ΄ ΔΟΥ Θεσσαλονίκης',
			'ΚΕΦΟΔΕ Αττικής', 'ΚΕΦΟΔΕ Θεσσαλονίκης', 'ΚΕΦΟΚ Αττικής', 'ΚΕΦΟΚ Θεσσαλονίκης',
		);
		$options = array_map( 'sanitize_text_field', (array) apply_filters( 'mbcp_tax_office_options', $options ) );
		self::sort_greek_options( $options );
		return array_values( array_unique( array_filter( $options ) ) );
	}

	private static function sort_greek_options( array &$options ): void {
		if ( class_exists( 'Collator' ) ) {
			$collator = new Collator( 'el_GR' );
			if ( $collator ) {
				$collator->sort( $options );
				return;
			}
		}
		natcasesort( $options );
		$options = array_values( $options );
	}

	public static function logo_shortcode( array $atts ): string {
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$atts    = shortcode_atts( array( 'size' => 'full', 'class' => 'mbcp-company-logo' ), $atts, 'mb_company_logo' );
		$custom_class = sanitize_html_class( $atts['class'] );
		$logo_class = 'mbcp-company-logo' . ( $custom_class && 'mbcp-company-logo' !== $custom_class ? ' ' . $custom_class : '' );
		$logo_id = absint( get_post_meta( $company_id, '_mbcp_logo_id', true ) );
		if ( ! $logo_id ) {
			if ( MBCP_Demo::company_is_demo( $company_id ) ) {
				$name = (string) get_post_meta( $company_id, '_mbcp_legal_name', true );
				return '<img class="' . esc_attr( $logo_class ) . '" src="' . esc_url( MBCP_URL . 'assets/demo/demo-company-logo.svg' ) . '" width="500" height="180" alt="' . esc_attr( $name ) . '">';
			}
			return '';
		}
		$name = (string) get_post_meta( $company_id, '_mbcp_legal_name', true );
		return wp_get_attachment_image( $logo_id, 'full', false, array( 'class' => $logo_class, 'alt' => $name ) );
	}

	public static function menu_items(): array {
		return array(
			'home'            => array( 'label' => 'Αρχική', 'target' => 'mb-home' ),
			'profile'         => array( 'label' => 'Προφίλ', 'target' => 'mb-profile' ),
			'company_details' => array( 'label' => 'Στοιχεία Εταιρείας', 'target' => 'mb-company-details' ),
			'announcements'  => array( 'label' => 'Ανακοινώσεις', 'target' => 'mb-announcements' ),
			'contact'         => array( 'label' => 'Επικοινωνία', 'target' => 'mb-contact' ),
		);
	}

	public static function font_options(): array {
		return array(
			'roboto'     => array(
				'label'  => 'Roboto',
				'family' => "'Roboto',Arial,sans-serif",
				'url'    => 'https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;600;700;800&display=swap',
			),
			'ubuntu'     => array(
				'label'  => 'Ubuntu',
				'family' => "'Ubuntu',Arial,sans-serif",
				'url'    => 'https://fonts.googleapis.com/css2?family=Ubuntu:wght@300;400;500;700&display=swap',
			),
			'geologica'  => array(
				'label'  => 'Geologica',
				'family' => "'Geologica',Arial,sans-serif",
				'url'    => 'https://fonts.googleapis.com/css2?family=Geologica:wght@300..900&display=swap',
			),
			'geom'       => array(
				'label'  => 'Geom',
				'family' => "'Geom',Arial,sans-serif",
				'url'    => 'https://fonts.googleapis.com/css2?family=Geom:wght@300..900&display=swap',
			),
			'open_sans'  => array(
				'label'  => 'Open Sans',
				'family' => "'Open Sans',Arial,sans-serif",
				'url'    => 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@300..800&display=swap',
			),
		);
	}

	public static function menu_shortcode( array $atts ): string {
		static $instance = 0;
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$selected = get_post_meta( $company_id, '_mbcp_menu_items', true );
		$selected = self::normalize_menu( $selected );
		$items    = self::menu_items();
		$instance++;
		$menu_id = 'mbcp-client-menu-' . $company_id . '-' . $instance;
		$out      = '<div class="mbcp-client-navigation" data-mbcp-client-navigation><button class="mbcp-client-menu-toggle" type="button" aria-expanded="false" aria-controls="' . esc_attr( $menu_id ) . '" data-mbcp-client-menu-toggle><span></span><span></span><span></span><b>Menu</b></button><nav class="mbcp-smooth-menu" id="' . esc_attr( $menu_id ) . '" aria-label="Πλοήγηση εταιρικής σελίδας"><ul>';
		foreach ( $items as $key => $item ) {
			if ( in_array( $key, $selected, true ) ) {
				$out .= '<li><a href="#' . esc_attr( $item['target'] ) . '" data-mbcp-scroll>' . esc_html( $item['label'] ) . '</a></li>';
			}
		}
		return $out . '</ul></nav></div>';
	}

	public static function normalize_menu( $selected ): array {
		if ( ! is_array( $selected ) ) {
			return array_keys( self::menu_items() );
		}
		$normalized = array_unique( array_map( 'sanitize_key', $selected ) );
		return array_values( array_intersect( array_keys( self::menu_items() ), $normalized ) );
	}

	public static function field_shortcode( array $atts ): string {
		$atts = shortcode_atts( array( 'field' => 'legal_name', 'fallback' => '' ), $atts, 'mb_company_field' );
		$company_id = self::current_company_id();
		$field      = sanitize_key( $atts['field'] );
		if ( ! $company_id || ! isset( self::allowed_fields()[ $field ] ) ) {
			return esc_html( $atts['fallback'] );
		}
		$value = (string) get_post_meta( $company_id, '_mbcp_' . $field, true );
		if ( 'email' === $field && is_email( $value ) ) {
			return '<a href="mailto:' . esc_attr( antispambot( $value ) ) . '">' . esc_html( antispambot( $value ) ) . '</a>';
		}
		if ( 'phone' === $field ) {
			return '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $value ) ) . '">' . esc_html( $value ) . '</a>';
		}
		return nl2br( esc_html( $value ?: $atts['fallback'] ) );
	}

	public static function kads_shortcode( array $atts ): string {
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$atts   = shortcode_atts( array( 'type' => 'all', 'layout' => 'list', 'columns' => 2 ), $atts, 'mb_company_kads' );
		$type   = in_array( $atts['type'], array( 'primary', 'secondary', 'all' ), true ) ? $atts['type'] : 'all';
		$layout = in_array( $atts['layout'], array( 'list', 'detailed-list', 'cards', 'table' ), true ) ? $atts['layout'] : 'list';
		$items  = array();
		if ( in_array( $type, array( 'primary', 'all' ), true ) ) {
			$code        = sanitize_text_field( (string) get_post_meta( $company_id, '_mbcp_primary_kad_code', true ) );
			$description = sanitize_text_field( (string) get_post_meta( $company_id, '_mbcp_primary_kad_description', true ) );
			if ( $code || $description ) {
				$items[] = array( 'code' => $code, 'description' => $description, 'kind' => 'primary' );
			}
		}
		if ( in_array( $type, array( 'secondary', 'all' ), true ) ) {
			$secondary = get_post_meta( $company_id, '_mbcp_secondary_kads', true );
			foreach ( is_array( $secondary ) ? $secondary : array() as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$code        = sanitize_text_field( (string) ( $item['code'] ?? '' ) );
				$description = sanitize_text_field( (string) ( $item['description'] ?? '' ) );
				if ( $code || $description ) {
					$items[] = array( 'code' => $code, 'description' => $description, 'kind' => 'secondary' );
				}
			}
		}
		if ( ! $items ) {
			return '<p class="mbcp-empty">Δεν έχουν προστεθεί ΚΑΔ.</p>';
		}
		$columns = min( 4, max( 1, absint( $atts['columns'] ) ) );
		if ( 'table' === $layout ) {
			$out = '<div class="mbcp-public-kads-table"><table><thead><tr><th>ΚΑΔ</th><th>Περιγραφή</th></tr></thead><tbody>';
			foreach ( $items as $index => $item ) {
				$out .= '<tr class="mbcp-kad-row-public mbcp-kad-row-public--' . esc_attr( $item['kind'] ) . '" data-mbcp-kad-index="' . esc_attr( $index + 1 ) . '"><td class="mbcp-kad-code">' . esc_html( $item['code'] ) . '</td><td class="mbcp-kad-description">' . esc_html( $item['description'] ) . '</td></tr>';
			}
			return $out . '</tbody></table></div>';
		}
		if ( 'detailed-list' === $layout ) {
			$out = '<div class="mbcp-public-kads mbcp-public-kads--detailed-list">';
			foreach ( $items as $index => $item ) {
				$label = 'primary' === $item['kind'] ? '<small>Κύριος ΚΑΔ</small>' : '';
				$out .= '<article class="mbcp-kad-item mbcp-kad-item--' . esc_attr( $item['kind'] ) . '" data-mbcp-kad-index="' . esc_attr( $index + 1 ) . '"><div>' . $label . '<strong class="mbcp-kad-code">' . esc_html( $item['code'] ) . '</strong></div><p class="mbcp-kad-description">' . esc_html( $item['description'] ) . '</p></article>';
			}
			return $out . '</div>';
		}
		$tag = 'cards' === $layout ? 'div' : 'ul';
		$out = '<' . $tag . ' class="mbcp-public-kads mbcp-public-kads--' . esc_attr( $layout ) . '" style="--mbcp-kad-columns:' . esc_attr( $columns ) . '">';
		foreach ( $items as $index => $item ) {
			$item_tag = 'cards' === $layout ? 'article' : 'li';
			$out .= '<' . $item_tag . ' class="mbcp-kad-item mbcp-kad-item--' . esc_attr( $item['kind'] ) . '" data-mbcp-kad-index="' . esc_attr( $index + 1 ) . '"><strong class="mbcp-kad-code">' . esc_html( $item['code'] ) . '</strong><span class="mbcp-kad-description">' . esc_html( $item['description'] ) . '</span></' . $item_tag . '>';
		}
		return $out . '</' . $tag . '>';
	}

	public static function primary_kad_shortcode( array $atts ): string {
		$atts = shortcode_atts( array( 'layout' => 'detailed-list', 'columns' => 1 ), $atts, 'mb_company_primary_kad' );
		return self::kads_shortcode( array( 'type' => 'primary', 'layout' => $atts['layout'], 'columns' => $atts['columns'] ) );
	}

	public static function secondary_kads_shortcode( array $atts ): string {
		$atts = shortcode_atts( array( 'layout' => 'detailed-list', 'columns' => 2 ), $atts, 'mb_company_secondary_kads' );
		return self::kads_shortcode( array( 'type' => 'secondary', 'layout' => $atts['layout'], 'columns' => $atts['columns'] ) );
	}

	public static function document_shortcode( array $atts ): string {
		$atts = shortcode_atts( array( 'type' => 'statute', 'label' => 'Προβολή καταστατικού' ), $atts, 'mb_company_document' );
		if ( 'statute' !== $atts['type'] || ! self::current_company_id() ) {
			return '';
		}
		$attachment_id = absint( get_post_meta( self::current_company_id(), '_mbcp_statute_id', true ) );
		$url           = $attachment_id ? wp_get_attachment_url( $attachment_id ) : '';
		return $url ? '<a class="mbcp-document-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $atts['label'] ) . '</a>' : '';
	}

	public static function members_shortcode( array $atts ): string {
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$atts    = shortcode_atts( array( 'layout' => 'cards', 'columns' => 3 ), $atts, 'mb_company_members' );
		$layout  = in_array( $atts['layout'], array( 'cards', 'list' ), true ) ? $atts['layout'] : 'cards';
		$columns = min( 4, max( 1, absint( $atts['columns'] ) ) );
		$members = get_post_meta( $company_id, '_mbcp_members', true );
		if ( ! is_array( $members ) || ! $members ) {
			return '<p class="mbcp-empty">Δεν έχουν προστεθεί ακόμη μέλη.</p>';
		}
		$out = '<div class="mbcp-public-members mbcp-public-members--' . esc_attr( $layout ) . '" style="--mbcp-member-columns:' . esc_attr( $columns ) . '">';
		foreach ( $members as $member ) {
			if ( ! is_array( $member ) ) {
				continue;
			}
			$name          = sanitize_text_field( $member['name'] ?? '' );
			$position      = sanitize_text_field( $member['position'] ?? '' );
			$participation = sanitize_text_field( $member['participation'] ?? '' );
			if ( ! $name && ! $position && ! $participation ) {
				continue;
			}
			$out .= '<article class="mbcp-member-item"><h3>' . esc_html( $name ) . '</h3>';
			$out .= $position ? '<p>' . esc_html( $position ) . '</p>' : '';
			$out .= $participation ? '<span>Συμμετοχή: ' . esc_html( $participation ) . '</span>' : '';
			$out .= '</article>';
		}
		return $out . '</div>';
	}

	/**
	 * Company members rendered with the same markup/classes as the YOOtheme Pro
	 * "Description List" element (uk-list + el-item / el-title / el-meta / el-content),
	 * so the theme styles it exactly like a native Description List.
	 *
	 * [mb_company_members_list layout="grid" title="name" meta="participation" content="position"]
	 */
	public static function members_list_shortcode( $atts ): string {
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'layout'              => 'grid',     // grid | stacked
				'title'               => 'name',     // name | position | participation | none
				'meta'                => 'participation',
				'content'             => 'position',
				'meta_position'       => 'below-title', // above-title | below-title | above-content | below-content
				'list'                => 'divider',  // divider | striped | bullet | none
				'size'                => 'default',  // default | large
				'title_width'         => '1-3',      // small | medium | large | xlarge | 1-2 | 1-3 | 1-4 | 2-5 | auto
				'breakpoint'          => 'm',        // s | m | l | xl
				'gutter'              => 'small',    // small | medium | default | large
				'leader'              => 'no',       // yes | no (grid only: dotted leader between title and content)
				'title_style'         => 'h5',       // default | h4 | h5 | h6 | bold | text-large
				'meta_style'          => 'meta',     // meta | muted | small | default
				'participation_label' => 'Συμμετοχή',
				'empty'               => 'Δεν έχουν προστεθεί ακόμη μέλη.',
				'class'               => '',
			),
			(array) $atts,
			'mb_company_members_list'
		);
		$pick = static fn( string $value, array $allowed, string $fallback ): string => in_array( $value, $allowed, true ) ? $value : $fallback;
		$fields        = array( 'name', 'position', 'participation', 'none' );
		$layout        = $pick( sanitize_key( $atts['layout'] ), array( 'grid', 'stacked' ), 'grid' );
		$title_field   = $pick( sanitize_key( $atts['title'] ), $fields, 'name' );
		$meta_field    = $pick( sanitize_key( $atts['meta'] ), $fields, 'participation' );
		$content_field = $pick( sanitize_key( $atts['content'] ), $fields, 'position' );
		$meta_position = $pick( sanitize_key( $atts['meta_position'] ), array( 'above-title', 'below-title', 'above-content', 'below-content' ), 'below-title' );
		$list_style    = $pick( sanitize_key( $atts['list'] ), array( 'divider', 'striped', 'bullet', 'none' ), 'divider' );
		$title_width   = $pick( sanitize_key( $atts['title_width'] ), array( 'small', 'medium', 'large', 'xlarge', '1-2', '1-3', '1-4', '2-5', 'auto' ), '1-3' );
		$breakpoint    = $pick( sanitize_key( $atts['breakpoint'] ), array( 's', 'm', 'l', 'xl' ), 'm' );
		$gutter        = $pick( sanitize_key( $atts['gutter'] ), array( 'small', 'medium', 'default', 'large' ), 'small' );
		$leader        = 'grid' === $layout && in_array( strtolower( (string) $atts['leader'] ), array( 'yes', '1', 'true' ), true );
		$title_class   = array( 'default' => '', 'h4' => 'uk-h4', 'h5' => 'uk-h5', 'h6' => 'uk-h6', 'bold' => 'uk-text-bold', 'text-large' => 'uk-text-large' )[ sanitize_key( $atts['title_style'] ) ] ?? 'uk-h5';
		$meta_class    = array( 'meta' => 'uk-text-meta', 'muted' => 'uk-text-muted', 'small' => 'uk-text-small', 'default' => '' )[ sanitize_key( $atts['meta_style'] ) ] ?? 'uk-text-meta';

		$members = get_post_meta( $company_id, '_mbcp_members', true );
		$items   = array();
		foreach ( is_array( $members ) ? $members : array() as $member ) {
			if ( ! is_array( $member ) ) {
				continue;
			}
			$values = array(
				'name'          => sanitize_text_field( $member['name'] ?? '' ),
				'position'      => sanitize_text_field( $member['position'] ?? '' ),
				'participation' => sanitize_text_field( $member['participation'] ?? '' ),
				'none'          => '',
			);
			if ( '' !== $values['participation'] && '' !== trim( (string) $atts['participation_label'] ) ) {
				$values['participation'] = sanitize_text_field( $atts['participation_label'] ) . ': ' . $values['participation'];
			}
			if ( '' === $values[ $title_field ] && '' === $values[ $meta_field ] && '' === $values[ $content_field ] ) {
				continue;
			}
			$items[] = $values;
		}
		if ( ! $items ) {
			return '' === trim( (string) $atts['empty'] ) ? '' : '<p class="mbcp-empty">' . esc_html( $atts['empty'] ) . '</p>';
		}

		$list_classes = array( 'uk-list', 'mbcp-members-dl' );
		if ( 'none' !== $list_style ) {
			$list_classes[] = 'uk-list-' . $list_style;
		}
		if ( 'large' === $atts['size'] ) {
			$list_classes[] = 'uk-list-large';
		}
		foreach ( preg_split( '/\s+/', (string) $atts['class'] ) as $extra_class ) {
			if ( $extra_class = sanitize_html_class( $extra_class ) ) {
				$list_classes[] = $extra_class;
			}
		}

		$el = static function ( string $role, string $text, string $class = '' ): string {
			if ( '' === $text ) {
				return '';
			}
			return '<div class="el-' . $role . ( $class ? ' ' . esc_attr( $class ) : '' ) . '">' . esc_html( $text ) . '</div>';
		};
		$width_class = 'auto' === $title_width ? 'uk-width-auto' : 'uk-width-' . $title_width . '@' . $breakpoint;
		$grid_class  = 'default' === $gutter ? '' : ' uk-grid-' . $gutter;

		$out = '<ul class="' . esc_attr( implode( ' ', $list_classes ) ) . '">';
		foreach ( $items as $values ) {
			$title   = $el( 'title', $values[ $title_field ], trim( $title_class . ' uk-margin-remove' ) );
			$meta    = $el( 'meta', $values[ $meta_field ], $meta_class );
			$content = '' === $values[ $content_field ] ? '' : '<div class="el-content uk-panel">' . esc_html( $values[ $content_field ] ) . '</div>';

			$title_block   = ( 'above-title' === $meta_position ? $meta : '' ) . $title . ( 'below-title' === $meta_position ? $meta : '' );
			$content_block = ( 'above-content' === $meta_position ? $meta : '' ) . $content . ( 'below-content' === $meta_position ? $meta : '' );

			$out .= '<li class="el-item">';
			if ( 'stacked' === $layout ) {
				$out .= $title_block . $content_block;
			} elseif ( $leader ) {
				$leader_title = '' === $values[ $title_field ] ? '' : '<div class="el-title uk-display-block ' . esc_attr( $title_class ) . ' uk-margin-remove" uk-leader>' . esc_html( $values[ $title_field ] ) . '</div>';
				$leader_left  = ( 'above-title' === $meta_position ? $meta : '' ) . $leader_title . ( 'below-title' === $meta_position ? $meta : '' );
				$out .= '<div class="uk-child-width-auto' . $grid_class . ' uk-flex-bottom" uk-grid><div class="uk-width-expand">' . $leader_left . '</div><div>' . $content_block . '</div></div>';
			} else {
				$out .= '<div class="uk-child-width-expand' . $grid_class . '" uk-grid><div class="' . esc_attr( $width_class ) . '">' . $title_block . '</div><div>' . $content_block . '</div></div>';
			}
			$out .= '</li>';
		}
		return $out . '</ul>';
	}

	public static function filings_shortcode( array $atts ): string {
		$company_id = self::current_company_id();
		if ( ! $company_id ) {
			return '';
		}
		$atts = shortcode_atts( array( 'type' => '', 'limit' => 50, 'layout' => 'list', 'columns' => 3, 'order' => '' ), $atts, 'mb_company_filings' );
		$requested_layout = sanitize_key( (string) $atts['layout'] );
		$layout = 'panels' === $requested_layout ? 'cards' : ( in_array( $requested_layout, array( 'list', 'buttons', 'cards', 'accordion' ), true ) ? $requested_layout : 'list' );
		$columns = min( 4, max( 1, absint( $atts['columns'] ) ) );
		// 4.11.8: χωρίς order ακολουθείται η σειρά που ορίζει ο πελάτης στο Panel· με order="asc|desc" ταξινόμηση κατά ημερομηνία.
		$requested_order = strtolower( (string) $atts['order'] );
		$orderby         = in_array( $requested_order, array( 'asc', 'desc' ), true ) ? array( 'date' => strtoupper( $requested_order ) ) : MBCP_Dashboard::filing_order();
		$meta_query = array( array( 'key' => '_mbcp_company_id', 'value' => $company_id, 'compare' => '=' ) );
		if ( 'announcements' === $atts['type'] ) {
			$meta_query[] = array(
				'key'     => '_mbcp_filing_type',
				'value'   => array( 'minutes', 'balance_sheet', 'announcement' ),
				'compare' => 'IN',
			);
		} elseif ( in_array( $atts['type'], array( 'minutes', 'balance_sheet', 'announcement', 'other' ), true ) ) {
			$meta_query[] = array( 'key' => '_mbcp_filing_type', 'value' => $atts['type'] );
		}
		$query = new WP_Query(
			array(
				'post_type'      => 'mbcp_filing',
				'post_status'    => 'publish',
				'posts_per_page' => min( 100, max( 1, absint( $atts['limit'] ) ) ),
				'meta_query'     => $meta_query,
				'orderby'        => $orderby,
			)
		);
		if ( ! $query->have_posts() ) {
			return '<p class="mbcp-empty">Δεν υπάρχουν ακόμη αναρτήσεις.</p>';
		}
		$labels = array( 'minutes' => 'Πρακτικό ΔΣ', 'balance_sheet' => 'Ισολογισμός', 'announcement' => 'Ανακοίνωση', 'other' => 'Λοιπή ανάρτηση' );
		$out = '<div class="mbcp-public-filings mbcp-public-filings--' . esc_attr( $layout ) . '" style="--mbcp-filing-columns:' . esc_attr( $columns ) . '">';
		if ( 'list' === $layout ) {
			$out .= '<ul>';
		}
		foreach ( $query->posts as $filing ) {
			$type = (string) get_post_meta( $filing->ID, '_mbcp_filing_type', true );
			$file = absint( get_post_meta( $filing->ID, '_mbcp_file_id', true ) );
			$url  = $file ? wp_get_attachment_url( $file ) : '';
			$title = get_the_title( $filing );
			$date  = get_the_date( 'd/m/Y', $filing );
			$label = $labels[ $type ] ?? $labels['other'];
			$link  = $url ? '<a class="mbcp-filing-button uk-button uk-button-default" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $title ) . '</a>' : '<strong>' . esc_html( $title ) . '</strong>';
			if ( 'buttons' === $layout ) {
				$out .= $url ? '<a class="mbcp-filing-button uk-button uk-button-default" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><small>' . esc_html( $label ) . '</small><span>' . esc_html( $title ) . '</span></a>' : '';
			} elseif ( 'cards' === $layout ) {
				$out .= '<article class="mbcp-filing-card-public uk-card uk-card-default uk-card-body"><span>' . esc_html( $label ) . '</span><h3>' . esc_html( $title ) . '</h3><time>' . esc_html( $date ) . '</time>' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Άνοιγμα PDF →</a>' : '' ) . '</article>';
			} elseif ( 'accordion' === $layout ) {
				$out .= '<details class="mbcp-filing-accordion-item"><summary><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $title ) . '</strong><time>' . esc_html( $date ) . '</time></summary><div>' . ( $url ? '<a class="mbcp-filing-button uk-button uk-button-default" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Άνοιγμα PDF</a>' : '' ) . '</div></details>';
			} else {
				$out .= '<li><time>' . esc_html( $date ) . '</time><span>' . esc_html( $label ) . '</span>' . $link . '</li>';
			}
		}
		if ( 'list' === $layout ) {
			$out .= '</ul>';
		}
		$out .= '</div>';
		wp_reset_postdata();
		return $out;
	}
}
