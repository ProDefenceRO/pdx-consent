<?php
/** Administrare: pagina de setări și jurnalul de consimțăminte (Setări > Consimțământ cookie-uri). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Consimțământ cookie-uri', 'Consimțământ cookie-uri', 'manage_options', 'pdxc', 'pdxc_admin_page' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting( 'pdxc', 'pdxc_settings', array( 'sanitize_callback' => 'pdxc_sanitize' ) );
	}
);

function pdxc_sanitize( $in ) {
	$d   = pdxc_defaults();
	$in  = is_array( $in ) ? $in : array();
	$out = array();

	$out['policy_version']   = substr( preg_replace( '/[^A-Za-z0-9._-]/', '', isset( $in['policy_version'] ) ? (string) $in['policy_version'] : '' ), 0, 20 );
	$out['policy_version']   = '' === $out['policy_version'] ? '1' : $out['policy_version'];
	$out['cookie_days']      = min( 395, max( 1, isset( $in['cookie_days'] ) ? (int) $in['cookie_days'] : $d['cookie_days'] ) );
	$out['retention_months'] = min( 120, max( 1, isset( $in['retention_months'] ) ? (int) $in['retention_months'] : $d['retention_months'] ) );
	foreach ( array( 'blocking', 'floating_button', 'delete_on_uninstall', 'respect_gpc', 'audit_alert', 'checkpoint_mail', 'credit' ) as $k ) {
		$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
	}
	foreach ( array( 'bg', 'text', 'accent', 'accent2' ) as $k ) {
		$c         = isset( $in[ $k ] ) ? sanitize_hex_color( $in[ $k ] ) : '';
		$out[ $k ] = $c ? $c : $d[ $k ];
	}
	foreach ( array( 'ro', 'en' ) as $l ) {
		$out['policy_url'][ $l ] = isset( $in['policy_url'][ $l ] ) ? esc_url_raw( trim( $in['policy_url'][ $l ] ) ) : '';
		$out['title'][ $l ]      = isset( $in['title'][ $l ] ) ? sanitize_text_field( $in['title'][ $l ] ) : '';
		$out['message'][ $l ]    = isset( $in['message'][ $l ] ) ? sanitize_textarea_field( $in['message'][ $l ] ) : '';
	}
	$out['audit_rate']    = min( 100, max( 0, isset( $in['audit_rate'] ) ? (int) $in['audit_rate'] : $d['audit_rate'] ) );
	$out['notify_email']  = isset( $in['notify_email'] ) ? sanitize_email( $in['notify_email'] ) : '';
	$out['allowed_hosts'] = isset( $in['allowed_hosts'] ) ? sanitize_textarea_field( $in['allowed_hosts'] ) : '';
	foreach ( array( 'patterns', 'cookies' ) as $k ) {
		$out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : $d[ $k ];
	}
	return $out;
}

function pdxc_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tab = isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'log', 'audit', 'reg', 'hub' ), true ) ? $_GET['tab'] : 'settings'; // phpcs:ignore
	echo '<div class="wrap"><h1>Consimțământ cookie-uri <small style="font-size:12px;opacity:.6">ProDefence Consent ' . esc_html( PDXC_VERSION ) . '</small></h1>';
	echo '<h2 class="nav-tab-wrapper">';
	$tabs = array( 'settings' => 'Setări', 'audit' => 'Audit', 'log' => 'Jurnal de consimțăminte', 'reg' => 'Înregistrare' );
	if ( pdxc_is_hub() ) {
		$tabs['hub'] = 'Instalări';
	} elseif ( 'hub' === $tab ) {
		$tab = 'settings';
	}
	foreach ( $tabs as $k => $label ) {
		printf( '<a class="nav-tab %s" href="%s">%s</a>', $tab === $k ? 'nav-tab-active' : '', esc_url( admin_url( 'options-general.php?page=pdxc&tab=' . $k ) ), esc_html( $label ) );
	}
	echo '</h2>';
	if ( 'log' === $tab ) {
		pdxc_admin_log();
	} elseif ( 'audit' === $tab ) {
		pdxc_admin_audit();
	} elseif ( 'reg' === $tab ) {
		pdxc_admin_reg();
	} elseif ( 'hub' === $tab ) {
		pdxc_admin_hub();
	} else {
		pdxc_admin_settings();
	}
	echo '</div>';
}

function pdxc_admin_settings() {
	$s = pdxc_settings();
	$n = 'pdxc_settings';
	echo '<form method="post" action="options.php">';
	settings_fields( 'pdxc' );
	echo '<table class="form-table" role="presentation">';

	printf( '<tr><th><label for="pdxc_v">Versiunea politicii</label></th><td><input id="pdxc_v" name="%s[policy_version]" value="%s" class="small-text"><p class="description">La schimbarea versiunii, bannerul reapare pentru toți vizitatorii și se cere un consimțământ nou. De schimbat când se modifică scopurile sau serviciile.</p></td></tr>', esc_attr( $n ), esc_attr( $s['policy_version'] ) );
	printf( '<tr><th><label for="pdxc_d">Valabilitatea alegerii (zile)</label></th><td><input id="pdxc_d" type="number" min="1" max="395" name="%s[cookie_days]" value="%d" class="small-text"><p class="description">După acest termen, bannerul reapare. Implicit 180 de zile.</p></td></tr>', esc_attr( $n ), (int) $s['cookie_days'] );
	printf( '<tr><th><label for="pdxc_r">Păstrarea jurnalului (luni)</label></th><td><input id="pdxc_r" type="number" min="1" max="120" name="%s[retention_months]" value="%d" class="small-text"><p class="description">Înregistrările mai vechi sunt șterse automat, zilnic.</p></td></tr>', esc_attr( $n ), (int) $s['retention_months'] );
	printf( '<tr><th>Blocare</th><td><label><input type="checkbox" name="%s[blocking]" value="1" %s> Blochează scripturile și cadrele terțe până la consimțământ</label></td></tr>', esc_attr( $n ), checked( $s['blocking'], 1, false ) );
	printf( '<tr><th>Buton de redeschidere</th><td><label><input type="checkbox" name="%s[floating_button]" value="1" %s> Afișează butonul „Setări cookie-uri" în colțul din stânga jos</label><p class="description">Alternativ: shortcodul <code>[pdx_consent_button]</code> sau orice link către <code>#pdx-consent</code> (de exemplu în meniul din subsol).</p></td></tr>', esc_attr( $n ), checked( $s['floating_button'], 1, false ) );

	printf( '<tr><th>Global Privacy Control</th><td><label><input type="checkbox" name="%s[respect_gpc]" value="1" %s> Tratează semnalul GPC al browserului ca refuz, fără a mai afișa bannerul</label><p class="description">Vizitatorul poate oricând să își schimbe alegerea din „Setări cookie-uri". Refuzul apare în jurnal cu acțiunea <code>gpc</code>.</p></td></tr>', esc_attr( $n ), checked( $s['respect_gpc'], 1, false ) );
	printf( '<tr><th><label for="pdxc_a">Auditor local (%% din afișări)</label></th><td><input id="pdxc_a" type="number" min="0" max="100" name="%s[audit_rate]" value="%d" class="small-text"><p class="description">Procentul de afișări de pagină care raportează acestui site ce domenii externe au fost contactate. 0 = oprit. Nu se păstrează date despre vizitator, doar constatări agregate.</p><p><label><input type="checkbox" name="%s[audit_alert]" value="1" %s> Trimite un e-mail la o constatare nouă (cel mult unul pe zi)</label></p></td></tr>', esc_attr( $n ), (int) $s['audit_rate'], esc_attr( $n ), checked( $s['audit_alert'], 1, false ) );
	printf( '<tr><th><label for="pdxc_h">Terți permiși fără consimțământ</label></th><td><textarea id="pdxc_h" class="large-text code" rows="3" name="%s[allowed_hosts]">%s</textarea><p class="description">Domenii externe strict necesare, câte unul pe rând (de exemplu <code>challenges.cloudflare.com</code>). Auditorul nu le semnalează. Se potrivesc și subdomeniile.</p></td></tr>', esc_attr( $n ), esc_textarea( $s['allowed_hosts'] ) );
	printf( '<tr><th>Jurnal: punct de control</th><td><label><input type="checkbox" name="%s[checkpoint_mail]" value="1" %s> Trimite săptămânal pe e-mail capătul lanțului de amprente</label><p class="description">Astfel dovada integrității jurnalului există și în afara site-ului.</p></td></tr>', esc_attr( $n ), checked( $s['checkpoint_mail'], 1, false ) );
	printf( '<tr><th><label for="pdxc_e">Adresa pentru notificări</label></th><td><input id="pdxc_e" type="email" class="regular-text" name="%s[notify_email]" value="%s" placeholder="%s"><p class="description">Gol = adresa administratorului site-ului.</p></td></tr>', esc_attr( $n ), esc_attr( $s['notify_email'] ), esc_attr( get_option( 'admin_email' ) ) );
	printf( '<tr><th>Mențiune</th><td><label><input type="checkbox" name="%s[credit]" value="1" %s> Afișează „ProDefence Consent" în fereastra de preferințe</label></td></tr>', esc_attr( $n ), checked( $s['credit'], 1, false ) );
	echo '<tr><th>Culori</th><td>';
	foreach ( array( 'bg' => 'Fundal', 'text' => 'Text', 'accent' => 'Accent', 'accent2' => 'Accent 2 (gradient)' ) as $k => $label ) {
		printf( '<label style="margin-right:16px"><input type="color" name="%s[%s]" value="%s"> %s</label>', esc_attr( $n ), esc_attr( $k ), esc_attr( $s[ $k ] ), esc_html( $label ) );
	}
	echo '</td></tr>';

	foreach ( array( 'ro' => 'română', 'en' => 'engleză' ) as $l => $label ) {
		$t = pdxc_texts( $l );
		printf( '<tr><th>Texte, %s</th><td>', esc_html( $label ) );
		printf( '<p><label>Adresa politicii de cookie-uri<br><input type="url" class="regular-text" name="%s[policy_url][%s]" value="%s"></label></p>', esc_attr( $n ), esc_attr( $l ), esc_attr( $s['policy_url'][ $l ] ) );
		printf( '<p><label>Titlu (gol = textul implicit)<br><input class="regular-text" name="%s[title][%s]" value="%s" placeholder="%s"></label></p>', esc_attr( $n ), esc_attr( $l ), esc_attr( $s['title'][ $l ] ), esc_attr( $t['title'] ) );
		printf( '<p><label>Mesaj (gol = textul implicit)<br><textarea class="large-text" rows="3" name="%s[message][%s]" placeholder="%s">%s</textarea></label></p>', esc_attr( $n ), esc_attr( $l ), esc_attr( $t['message'] ), esc_textarea( $s['message'][ $l ] ) );
		echo '</td></tr>';
	}

	printf( '<tr><th><label for="pdxc_p">Șabloane de blocare</label></th><td><textarea id="pdxc_p" class="large-text code" rows="10" name="%s[patterns]">%s</textarea><p class="description">Câte unul pe rând: <code>fragment din adresa scriptului | categorie</code>. Categorii: <code>preferences</code>, <code>statistics</code>, <code>marketing</code>. Se aplică primul șablon care se potrivește.</p></td></tr>', esc_attr( $n ), esc_textarea( $s['patterns'] ) );
	printf( '<tr><th><label for="pdxc_c">Inventarul de cookie-uri</label></th><td><textarea id="pdxc_c" class="large-text code" rows="10" name="%s[cookies]">%s</textarea><p class="description">Câte unul pe rând: <code>nume | serviciu | categorie | durată RO | scop RO | durată EN | scop EN</code>. Un nume terminat cu <code>*</code> acoperă un prefix. Din inventar se generează tabelul <code>[pdx_cookie_table]</code> și tot de aici se știe ce cookie-uri se șterg la retragerea consimțământului.</p></td></tr>', esc_attr( $n ), esc_textarea( $s['cookies'] ) );
	printf( '<tr><th>Dezinstalare</th><td><label><input type="checkbox" name="%s[delete_on_uninstall]" value="1" %s> La ștergerea pluginului, șterge și setările și jurnalul de consimțăminte</label></td></tr>', esc_attr( $n ), checked( $s['delete_on_uninstall'], 1, false ) );

	echo '</table>';
	submit_button();
	echo '</form>';
}

function pdxc_admin_log() {
	global $wpdb;
	$table = pdxc_table();
	$q     = isset( $_GET['consent_id'] ) ? strtolower( preg_replace( '/[^0-9a-fA-F-]/', '', (string) wp_unslash( $_GET['consent_id'] ) ) ) : ''; // phpcs:ignore
	$page  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ); // phpcs:ignore
	$per   = 50;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $q ) {
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE consent_id = %s", $q ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE consent_id = %s ORDER BY id DESC LIMIT %d OFFSET %d", $q, $per, ( $page - 1 ) * $per ) );
	} else {
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ) );
	}
	// phpcs:enable

	echo '<form method="get" style="margin:16px 0"><input type="hidden" name="page" value="pdxc"><input type="hidden" name="tab" value="log">';
	printf( '<label>Caută după ID de consimțământ <input name="consent_id" value="%s" class="regular-text code"></label> ', esc_attr( $q ) );
	submit_button( 'Caută', 'secondary', '', false );
	printf( ' <a class="button" href="%s">Export CSV</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pdxc_export' ), 'pdxc_export' ) ) );
	printf( ' <a class="button" href="%s">Manifest de integritate</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pdxc_manifest' ), 'pdxc_manifest' ) ) );
	printf( ' <a class="button button-primary" href="%s">Verifică integritatea</a>', esc_url( wp_nonce_url( admin_url( 'options-general.php?page=pdxc&tab=log&verify=1' ), 'pdxc_verify' ) ) );
	echo '</form>';
	if ( isset( $_GET['verify'] ) && check_admin_referer( 'pdxc_verify' ) ) {
		$v = pdxc_log_verify();
		if ( $v['ok'] ) {
			printf( '<div class="notice notice-success inline"><p><strong>Lanț valid.</strong> %d înregistrări verificate (ID %d - %d). Capătul lanțului: <code>%s</code>. Amprente cu cheie: %s.</p></div>', (int) $v['count'], (int) $v['first_id'], (int) $v['last_id'], esc_html( $v['head'] ), $v['keyed'] ? 'da' : 'nu (definiți <code>PDXC_LOG_KEY</code> în wp-config.php)' );
		} else {
			printf( '<div class="notice notice-error inline"><p><strong>Lanț rupt la înregistrarea cu ID %d.</strong> Jurnalul a fost modificat, o înregistrare a fost ștearsă din interior sau cheia <code>PDXC_LOG_KEY</code> s-a schimbat. Înregistrările de până la acest ID (%d) sunt consistente.</p></div>', (int) $v['bad_id'], (int) $v['count'] );
		}
	}
	printf( '<p>%d înregistrări. Ora este UTC. Vizitatorul își vede ID-ul în fereastra de preferințe.</p>', (int) $total );

	echo '<table class="widefat striped"><thead><tr><th>Data (UTC)</th><th>ID consimțământ</th><th>Acțiune</th><th>Alegeri</th><th>Versiune</th><th>Limbă</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="6">Nicio înregistrare.</td></tr>';
	}
	foreach ( (array) $rows as $r ) {
		$c    = json_decode( $r->choices, true );
		$list = array();
		foreach ( (array) $c as $k => $v ) {
			$list[] = $k . ': ' . ( $v ? 'da' : 'nu' );
		}
		printf( '<tr><td>%s</td><td><code>%s</code></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $r->created_at ), esc_html( $r->consent_id ), esc_html( $r->action ), esc_html( implode( ', ', $list ) ), esc_html( $r->policy_version ), esc_html( $r->lang ) );
	}
	echo '</tbody></table>';

	$pages = (int) ceil( $total / $per );
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( // phpcs:ignore
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $page,
				'total'   => $pages,
			)
		) . '</div></div>';
	}
}

add_action(
	'admin_post_pdxc_export',
	function () {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Acces interzis.' );
		}
		check_admin_referer( 'pdxc_export' );
		$table = pdxc_table();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consimtaminte-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'id', 'created_at_utc', 'consent_id', 'action', 'choices', 'policy_version', 'lang', 'ip_hash', 'prev_hash', 'row_hash' ) );
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE id > %d ORDER BY id ASC LIMIT 2000", $last ), ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['id'], $r['created_at'], $r['consent_id'], $r['action'], $r['choices'], $r['policy_version'], $r['lang'], $r['ip_hash'], $r['prev_hash'], $r['row_hash'] ) );
				$last = (int) $r['id'];
			}
		} while ( $rows );
		fclose( $out );
		exit;
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( PDXC_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=pdxc' ) ) . '">Setări</a>' );
		return $links;
	}
);

/** Manifest de integritate: starea lanțului la momentul descărcării, de păstrat alături de exportul CSV. */
add_action(
	'admin_post_pdxc_manifest',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Acces interzis.' );
		}
		check_admin_referer( 'pdxc_manifest' );
		$v = pdxc_log_verify();
		$m = array(
			'site'          => home_url(),
			'generated_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'plugin'        => 'pdx-consent ' . PDXC_VERSION,
			'algorithm'     => $v['keyed'] ? 'HMAC-SHA256 (PDXC_LOG_KEY)' : 'SHA-256',
			'chain_valid'   => $v['ok'],
			'broken_at_id'  => $v['bad_id'],
			'records'       => $v['count'],
			'first_id'      => $v['first_id'],
			'last_id'       => $v['last_id'],
			'head_hash'     => $v['head'],
			'row_hash_of'   => 'prev_hash, consent_id, created_at, policy_version, action, choices, lang, ip_hash; unite cu newline',
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="manifest-consimtaminte-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore
		exit;
	}
);

function pdxc_admin_audit() {
	update_option( 'pdxc_audit_seen', time(), false );
	$s      = pdxc_settings();
	$labels = pdxc_audit_labels();
	$all    = pdxc_audit_findings();
	uasort(
		$all,
		function ( $a, $b ) {
			return $a['sev'] === $b['sev'] ? $b['last'] - $a['last'] : ( 'high' === $a['sev'] ? -1 : 1 );
		}
	);
	if ( ! (int) $s['audit_rate'] ) {
		echo '<div class="notice notice-warning inline"><p>Auditorul este oprit (0% din afișări). Se pornește din Setări.</p></div>';
	}
	printf( '<p>Auditorul verifică, pe %d%% din afișările vizitatorilor neautentificați, ce cookie-uri există și ce domenii externe au fost contactate, apoi le compară cu inventarul și cu alegerea vizitatorului. Rapoartele vin din browsere și pot fi falsificate: confirmați o constatare înainte de a acționa.</p>', (int) $s['audit_rate'] );
	if ( ! $all ) {
		echo '<p><strong>Nicio constatare.</strong></p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Gravitate</th><th>Constatare</th><th>Nume</th><th>Apariții</th><th>Prima / ultima (UTC)</th><th>Pagină de exemplu</th><th></th></tr></thead><tbody>';
	foreach ( $all as $key => $f ) {
		list( $type, $name ) = explode( '|', $key, 2 );
		if ( ! isset( $labels[ $type ] ) ) {
			continue;
		}
		printf(
			'<tr><td>%s</td><td><strong>%s</strong><br><span class="description">%s</span></td><td><code>%s</code></td><td>%d</td><td>%s<br>%s</td><td><code>%s</code></td><td><a href="%s">Șterge</a></td></tr>',
			'high' === $f['sev'] ? '<span style="color:#b32d2e;font-weight:600">ridicată</span>' : ( 'low' === $f['sev'] ? 'informativă' : 'medie' ),
			esc_html( $labels[ $type ][0] ),
			esc_html( $labels[ $type ][1] ),
			esc_html( $name ),
			(int) $f['n'],
			esc_html( gmdate( 'Y-m-d H:i', $f['first'] ) ),
			esc_html( gmdate( 'Y-m-d H:i', $f['last'] ) ),
			esc_html( $f['path'] ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pdxc_audit_clear&key=' . rawurlencode( $key ) ), 'pdxc_audit_clear' ) )
		);
	}
	echo '</tbody></table>';
	printf( '<p><a class="button" href="%s">Golește toate constatările</a> <span class="description">O constatare ștearsă reapare dacă problema persistă.</span></p>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pdxc_audit_clear' ), 'pdxc_audit_clear' ) ) );
}

add_action(
	'admin_post_pdxc_audit_clear',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Acces interzis.' );
		}
		check_admin_referer( 'pdxc_audit_clear' );
		if ( isset( $_GET['key'] ) ) {
			$all = pdxc_audit_findings();
			unset( $all[ (string) wp_unslash( $_GET['key'] ) ] ); // phpcs:ignore
			update_option( 'pdxc_audit', $all, false );
		} else {
			update_option( 'pdxc_audit', array(), false );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=pdxc&tab=audit' ) );
		exit;
	}
);
