<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ωράριο υποστήριξης ανά ημέρα και αργίες, από τις Ρυθμίσεις.
 *
 * Υπολογίζει αν η υποστήριξη είναι online τώρα (στη ζώνη ώρας του WordPress) και πότε
 * ανοίγει ξανά, και αποδίδει την ένδειξη «Είμαστε online» / «Αφήστε μήνυμα» για το Panel
 * του πελάτη και το inbox της υποστήριξης. Η ένδειξη ανανεώνεται μόνη της στο tickets.js.
 */
final class MBCP_Support_Hours {
	public const DAYS = array( 1 => 'Δευτέρα', 2 => 'Τρίτη', 3 => 'Τετάρτη', 4 => 'Πέμπτη', 5 => 'Παρασκευή', 6 => 'Σάββατο', 7 => 'Κυριακή' );
	private const DAYS_ACCUSATIVE = array( 1 => 'τη Δευτέρα', 2 => 'την Τρίτη', 3 => 'την Τετάρτη', 4 => 'την Πέμπτη', 5 => 'την Παρασκευή', 6 => 'το Σάββατο', 7 => 'την Κυριακή' );

	public static function init(): void {
		add_action( 'wp_ajax_mbcp_support_hours', array( __CLASS__, 'ajax_badge' ) );
	}

	public static function enabled(): bool {
		return '1' === (string) MBCP_Plugin::setting( 'support_hours_enabled', '0' );
	}

	public static function default_schedule(): array {
		$schedule = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$schedule[ $day ] = array( 'on' => $day <= 5 ? '1' : '0', 'from' => '09:00', 'to' => '17:00' );
		}
		return $schedule;
	}

	public static function schedule(): array {
		$saved    = MBCP_Plugin::setting( 'support_hours', array() );
		$schedule = self::default_schedule();
		if ( is_array( $saved ) ) {
			foreach ( $schedule as $day => $defaults ) {
				if ( isset( $saved[ $day ] ) && is_array( $saved[ $day ] ) ) {
					$schedule[ $day ] = array_merge( $defaults, array_intersect_key( $saved[ $day ], $defaults ) );
				}
			}
		}
		return $schedule;
	}

	/** Αργίες ως ημερομηνίες Y-m-d. Δέχεται μία ημερομηνία ανά γραμμή, σε μορφή 25/12/2026 ή 2026-12-25. */
	public static function holidays(): array {
		$dates = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) MBCP_Plugin::setting( 'support_holidays', '' ) ) as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $line, $m ) || preg_match( '/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $line, $m ) ) {
				list( $year, $month, $day ) = 4 === strlen( $m[1] ) ? array( (int) $m[1], (int) $m[2], (int) $m[3] ) : array( (int) $m[3], (int) $m[2], (int) $m[1] );
				if ( checkdate( $month, $day, $year ) ) {
					$dates[] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
				}
			}
		}
		return array_values( array_unique( $dates ) );
	}

	/** Τα διαστήματα λειτουργίας μιας συγκεκριμένης ημερομηνίας (κενό αν είναι κλειστά ή αργία). */
	private static function window_for( DateTimeImmutable $date, array $schedule, array $holidays ): array {
		$day = (int) $date->format( 'N' );
		$row = $schedule[ $day ] ?? null;
		if ( ! $row || '1' !== (string) $row['on'] || in_array( $date->format( 'Y-m-d' ), $holidays, true ) ) {
			return array();
		}
		$open  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date->format( 'Y-m-d' ) . ' ' . $row['from'], $date->getTimezone() );
		$close = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date->format( 'Y-m-d' ) . ' ' . $row['to'], $date->getTimezone() );
		if ( ! $open || ! $close || $close <= $open ) {
			return array();
		}
		return array( 'open' => $open->getTimestamp(), 'close' => $close->getTimestamp() );
	}

	public static function state( ?int $now = null ): array {
		$now      = $now ?? time();
		$timezone = wp_timezone();
		$today    = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $timezone )->setTime( 0, 0 );
		$schedule = self::schedule();
		$holidays = self::holidays();
		$window   = self::window_for( $today, $schedule, $holidays );
		$online   = $window && $now >= $window['open'] && $now < $window['close'];
		$next_open = 0;
		for ( $offset = 0; $offset <= 21 && ! $next_open; $offset++ ) {
			$candidate = self::window_for( $today->modify( '+' . $offset . ' days' ), $schedule, $holidays );
			if ( $candidate && $candidate['open'] > $now ) {
				$next_open = $candidate['open'];
			}
		}
		return array(
			'enabled'    => self::enabled(),
			'online'     => $online,
			'closes_at'  => $online ? $window['close'] : 0,
			'next_open'  => $next_open,
			'next_change'=> $online ? $window['close'] : $next_open,
		);
	}

	/** «σήμερα στις 09:00», «αύριο στις 09:00», «τη Δευτέρα στις 09:00» ή «στις 03/01 στις 09:00». */
	public static function when_label( int $timestamp, ?int $now = null ): string {
		$timezone = wp_timezone();
		$target   = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $timezone );
		$today    = ( new DateTimeImmutable( '@' . ( $now ?? time() ) ) )->setTimezone( $timezone )->setTime( 0, 0 );
		$days     = (int) $today->diff( $target->setTime( 0, 0 ) )->format( '%r%a' );
		$time     = $target->format( 'H:i' );
		if ( 0 === $days ) {
			return 'σήμερα στις ' . $time;
		}
		if ( 1 === $days ) {
			return 'αύριο στις ' . $time;
		}
		if ( $days < 7 ) {
			return self::DAYS_ACCUSATIVE[ (int) $target->format( 'N' ) ] . ' στις ' . $time;
		}
		return 'στις ' . $target->format( 'd/m' ) . ', ' . $time;
	}

	/** Η ένδειξη ωραρίου. $context: 'customer' (πλήρης, με εβδομαδιαίο ωράριο) ή 'admin' (συμπαγής). */
	public static function badge_html( string $context = 'customer' ): string {
		if ( ! self::enabled() ) {
			return '';
		}
		$state    = self::state();
		$timezone = wp_timezone();
		$online   = $state['online'];
		if ( $online ) {
			$title    = 'Είμαστε online';
			$subtitle = 'admin' === $context ? 'Εντός ωραρίου έως ' . wp_date( 'H:i', $state['closes_at'], $timezone ) : 'Απαντάμε άμεσα · σήμερα έως ' . wp_date( 'H:i', $state['closes_at'], $timezone );
		} else {
			$title    = 'admin' === $context ? 'Εκτός ωραρίου' : 'Αφήστε μας μήνυμα';
			$subtitle = $state['next_open'] ? ( 'admin' === $context ? 'Ανοίγει ' : 'Είμαστε εκτός ωραρίου· θα απαντήσουμε ' ) . self::when_label( $state['next_open'] ) : 'Είμαστε εκτός ωραρίου· θα απαντήσουμε το συντομότερο.';
		}
		$html  = '<div class="mbcp-hours-badge mbcp-hours-badge--' . esc_attr( $context ) . ' ' . ( $online ? 'is-online' : 'is-offline' ) . '" data-mbcp-support-hours="' . esc_attr( $context ) . '" data-next-change="' . esc_attr( $state['next_change'] ) . '" role="status">';
		$html .= '<span class="mbcp-hours-dot" aria-hidden="true"></span><span class="mbcp-hours-copy"><strong>' . esc_html( $title ) . '</strong><small>' . esc_html( $subtitle ) . '</small></span>';
		if ( 'customer' === $context ) {
			$html .= self::week_html();
		}
		return $html . '</div>';
	}

	private static function week_html(): string {
		$today = (int) wp_date( 'N' );
		$html  = '<details class="mbcp-hours-week"><summary>Ωράριο υποστήριξης</summary><ul>';
		foreach ( self::schedule() as $day => $row ) {
			$hours = '1' === (string) $row['on'] ? $row['from'] . '–' . $row['to'] : 'Κλειστά';
			$html .= '<li class="' . ( $day === $today ? 'is-today' : '' ) . '"><span>' . esc_html( self::DAYS[ $day ] ) . '</span><b>' . esc_html( $hours ) . '</b></li>';
		}
		$html .= '</ul>';
		$upcoming = array_values( array_filter( self::holidays(), static fn( string $date ): bool => $date >= wp_date( 'Y-m-d' ) ) );
		if ( $upcoming ) {
			sort( $upcoming );
			$labels = array_map( static fn( string $date ): string => date_i18n( 'd/m', strtotime( $date ) ), array_slice( $upcoming, 0, 4 ) );
			$html  .= '<p>Κλειστά λόγω αργίας: ' . esc_html( implode( ', ', $labels ) ) . '</p>';
		}
		return $html . '</details>';
	}

	public static function ajax_badge(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		$context = 'admin' === sanitize_key( wp_unslash( $_POST['context'] ?? '' ) ) ? 'admin' : 'customer';
		$state   = self::state();
		wp_send_json_success( array( 'html' => self::badge_html( $context ), 'online' => $state['online'], 'enabled' => self::enabled() ) );
	}

	/** Καθαρισμός των ρυθμίσεων ωραρίου από τη φόρμα των Ρυθμίσεων. */
	public static function sanitize( array $input ): array {
		$schedule = self::default_schedule();
		$raw      = is_array( $input['support_hours'] ?? null ) ? $input['support_hours'] : array();
		foreach ( $schedule as $day => $defaults ) {
			$row  = is_array( $raw[ $day ] ?? null ) ? $raw[ $day ] : array();
			$from = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) ( $row['from'] ?? '' ) ) ? (string) $row['from'] : $defaults['from'];
			$to   = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', (string) ( $row['to'] ?? '' ) ) ? (string) $row['to'] : $defaults['to'];
			if ( '24:00' === $to ) {
				$to = '23:59';
			}
			$schedule[ $day ] = array( 'on' => empty( $row['on'] ) ? '0' : '1', 'from' => $from, 'to' => $to <= $from ? $defaults['to'] : $to );
		}
		return array(
			'support_hours_enabled' => empty( $input['support_hours_enabled'] ) ? '0' : '1',
			'support_hours'         => $schedule,
			'support_holidays'      => sanitize_textarea_field( $input['support_holidays'] ?? '' ),
		);
	}

	public static function settings_row(): string {
		$schedule = self::schedule();
		$html  = '<tr><th>Ωράριο υποστήριξης</th><td class="mbcp-hours-settings">';
		$html .= '<label><input type="checkbox" name="mbcp_settings[support_hours_enabled]" value="1" ' . checked( self::enabled(), true, false ) . '> Εμφάνιση ένδειξης «Είμαστε online / Αφήστε μήνυμα» σύμφωνα με το ωράριο</label>';
		$html .= '<table class="mbcp-hours-table"><thead><tr><th>Ημέρα</th><th>Ανοιχτά</th><th>Από</th><th>Έως</th></tr></thead><tbody>';
		foreach ( $schedule as $day => $row ) {
			$name  = 'mbcp_settings[support_hours][' . $day . ']';
			$html .= '<tr><td>' . esc_html( self::DAYS[ $day ] ) . '</td><td><input type="checkbox" name="' . esc_attr( $name ) . '[on]" value="1" ' . checked( '1', (string) $row['on'], false ) . ' aria-label="' . esc_attr( self::DAYS[ $day ] . ' ανοιχτά' ) . '"></td><td><input type="time" name="' . esc_attr( $name ) . '[from]" value="' . esc_attr( $row['from'] ) . '"></td><td><input type="time" name="' . esc_attr( $name ) . '[to]" value="' . esc_attr( $row['to'] ) . '"></td></tr>';
		}
		$html .= '</tbody></table>';
		$html .= '<p><label for="mbcp-support-holidays"><strong>Αργίες / κλειστές ημέρες</strong></label><br><textarea id="mbcp-support-holidays" class="large-text" rows="3" name="mbcp_settings[support_holidays]" placeholder="25/12/2026&#10;26/12/2026">' . esc_textarea( (string) MBCP_Plugin::setting( 'support_holidays', '' ) ) . '</textarea></p>';
		$state = self::state();
		$html .= '<p class="description">Μία ημερομηνία ανά γραμμή (π.χ. 25/12/2026). Οι ώρες ακολουθούν τη ζώνη ώρας του WordPress (' . esc_html( wp_timezone_string() ) . '). Τώρα: <strong>' . ( $state['online'] ? 'online' : 'εκτός ωραρίου' ) . '</strong>' . ( ! $state['online'] && $state['next_open'] ? ', ανοίγει ' . esc_html( self::when_label( $state['next_open'] ) ) : '' ) . '.</p>';
		return $html . '</td></tr>';
	}
}
