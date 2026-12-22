<?php
/**
 * Consent Kit admin: Settings > Consent Kit, with three tabs (Settings, Consent log, Banner versions),
 * homepage checks, and the old Tools > Consent log address redirected here. Loaded only in wp-admin.
 *
 * Everything saved here goes through consent_kit_validate(), the same check the REST config route uses,
 * so settings saved in wp-admin and settings pushed with configure.py always have the same shape.
 */

defined( 'ABSPATH' ) || exit;

const CONSENT_KIT_PAGE = 'consent-kit';

/* ---------------------------------------------------------------- what the checks know */

/**
 * Trackers the settings screen recognises. Each entry: host fragments, name, purpose, whether Google
 * Consent Mode already controls it, and the cookies it usually sets. Durations come from each
 * provider's own documentation; an empty duration means "check the cookie audit".
 *
 * "impact" says what the site owner loses for visitors who don't accept, while the tracker is held
 * back ("impactConsentMode" while it runs under Consent Mode instead). "hides" lists what those
 * visitors stop seeing, by the held script that shows it. Kinds are popup, form and chat.
 */
function consent_kit_tracker_library() {
	return array(
		'google-tag'    => array(
			'hosts'             => array( 'googletagmanager.com', 'google-analytics.com' ),
			'name'              => 'Google Analytics or Google Tag Manager',
			'purpose'           => 'Measures how visitors use the site',
			'impact'            => "Their visits aren't counted. If you use Tag Manager, nothing it loads runs either.",
			'impactConsentMode' => "Their visits aren't counted as usual. Google may estimate them if the site has enough traffic.",
			'consentMode'       => true,
			'cookies'           => array(
				array( '_ga', '2 years' ),
				array( '_ga_<ID>', '2 years' ),
			),
		),
		'google-ads'    => array(
			'hosts'             => array( 'googleadservices.com', 'googleads.g.doubleclick.net' ),
			'name'              => 'Google Ads',
			'purpose'           => 'Measures which ads lead to visits',
			'impact'            => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'impactConsentMode' => "Conversions from their visits aren't recorded as usual. Google may estimate them.",
			'consentMode'       => true,
			'cookies'           => array( array( '_gcl_au', '90 days' ) ),
		),
		'meta'          => array(
			'hosts'   => array( 'connect.facebook.net' ),
			'name'    => 'Meta Pixel',
			'purpose' => 'Measures visits from Facebook and Instagram ads',
			'impact'  => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'cookies' => array( array( '_fbp', '90 days' ) ),
		),
		'clarity'       => array(
			'hosts'   => array( 'clarity.ms' ),
			'name'    => 'Microsoft Clarity',
			'purpose' => 'Records how visitors use pages (heatmaps and session recordings)',
			'impact'  => "Their visits aren't recorded, so heatmaps and recordings leave them out.",
			'cookies' => array(
				array( '_clck', '1 year' ),
				array( '_clsk', '1 day' ),
			),
		),
		'hotjar'        => array(
			'hosts'   => array( 'hotjar.com' ),
			'name'    => 'Hotjar',
			'purpose' => 'Records how visitors use pages (heatmaps and session recordings)',
			'impact'  => "Their visits aren't recorded, so heatmaps and recordings leave them out.",
			'cookies' => array(
				array( '_hjSessionUser_<ID>', '1 year' ),
				array( '_hjSession_<ID>', '30 minutes' ),
			),
		),
		'klaviyo'       => array(
			'hosts'   => array( 'klaviyo.com' ),
			'name'    => 'Klaviyo',
			'purpose' => 'Recognises returning visitors for email marketing',
			'impact'  => "What they look at isn't linked to email profiles.",
			'hides'   => array(
				'klaviyo.com' => array(
					'text'  => "Its sign-up forms and pop-ups don't show.",
					'kinds' => array( 'form', 'popup' ),
				),
			),
			'cookies' => array( array( '__kla_id', '2 years' ) ),
		),
		'pinterest'     => array(
			'hosts'   => array( 'pinimg.com', 'ct.pinterest.com' ),
			'name'    => 'Pinterest Tag',
			'purpose' => 'Measures visits from Pinterest',
			'impact'  => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'cookies' => array( array( '_pin_unauth', '1 year' ) ),
		),
		'tiktok'        => array(
			'hosts'   => array( 'analytics.tiktok.com' ),
			'name'    => 'TikTok Pixel',
			'purpose' => 'Measures visits from TikTok ads',
			'impact'  => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'cookies' => array( array( '_ttp', '13 months' ) ),
		),
		'microsoft-ads' => array(
			'hosts'   => array( 'bat.bing.com' ),
			'name'    => 'Microsoft Advertising',
			'purpose' => 'Measures which Bing ads lead to visits',
			'impact'  => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'cookies' => array(
				array( '_uetsid', '1 day' ),
				array( '_uetvid', '13 months' ),
			),
		),
		'linkedin'      => array(
			'hosts'   => array( 'snap.licdn.com' ),
			'name'    => 'LinkedIn Insight Tag',
			'purpose' => 'Measures visits from LinkedIn ads',
			'impact'  => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'cookies' => array(),
		),
		'x'             => array(
			'hosts'   => array( 'static.ads-twitter.com' ),
			'name'    => 'X (Twitter) Pixel',
			'purpose' => 'Measures visits from X ads',
			'impact'  => "The tag doesn't count conversions from their visits or add them to your website audiences.",
			'cookies' => array(),
		),
		'wecantrack'    => array(
			'hosts'   => array( 'wct-3.com', 'wecantrack.com' ),
			'name'    => 'WeCanTrack',
			'purpose' => 'Records which affiliate links visitors use',
			'impact'  => "Their affiliate clicks aren't linked to pages. The affiliate networks still record the commissions.",
			'cookies' => array( array( '_wctrck', '' ) ),
		),
		'jetpack-stats' => array(
			'hosts'   => array( 'stats.wp.com' ),
			'name'    => 'Jetpack Stats',
			'purpose' => 'Measures how visitors use the site',
			'impact'  => "Their visits aren't counted.",
			'cookies' => array(),
		),
		'hubspot'       => array(
			'hosts'   => array( 'js.hs-scripts.com', 'js.hs-analytics.net', 'js.hsforms.net' ),
			'name'    => 'HubSpot',
			'purpose' => 'Tracks visits for HubSpot marketing',
			'impact'  => "Their visits aren't tracked in HubSpot.",
			'hides'   => array(
				'js.hsforms.net'    => array(
					'text'  => "Its forms on your pages don't show, so these visitors can't fill them in.",
					'kinds' => array( 'form' ),
				),
				'js.hs-scripts.com' => array(
					'text'  => "Its pop-up forms and live chat don't show.",
					'kinds' => array( 'popup', 'chat' ),
				),
			),
			'cookies' => array(),
		),
	);
}

/**
 * Plugins and widgets that show something to visitors. When one is held back, it disappears for
 * everyone who doesn't accept. Found by plugin folder (a script the site serves itself) or by script
 * host. They are never held back automatically. "scripts" are file names a wp.block entry may use on
 * their own. "coveredBy" is the folder of a plugin that shows those visitors a version that stores
 * nothing, which only works while the "coverNeeds" file is not held back.
 */
function consent_kit_visible_plugins() {
	$popups = "Its pop-ups don't appear.";
	$chat   = "The chat doesn't appear.";
	return array(
		'convert-pro'  => array(
			'name'       => 'Convert Pro',
			'folders'    => array( 'convertpro' ),
			'scripts'    => array( 'cp-popup.min.js', 'cp-popup.js' ),
			'text'       => $popups,
			'kinds'      => array( 'popup' ),
			'coveredBy'  => 'cp-consent-fallback',
			'coverNeeds' => 'cp-popup.min.css',
		),
		'optinmonster' => array(
			'name'    => 'OptinMonster',
			'folders' => array( 'optinmonster' ),
			'hosts'   => array( 'omappapi.com' ),
			'text'    => $popups,
			'kinds'   => array( 'popup' ),
		),
		'popup-maker'  => array(
			'name'    => 'Popup Maker',
			'folders' => array( 'popup-maker' ),
			'text'    => $popups,
			'kinds'   => array( 'popup' ),
		),
		'thrive-leads' => array(
			'name'    => 'Thrive Leads',
			'folders' => array( 'thrive-leads' ),
			'text'    => "Its pop-ups and sign-up forms don't appear or don't work.",
			'kinds'   => array( 'popup', 'form' ),
		),
		'hustle'       => array(
			'name'    => 'Hustle',
			'folders' => array( 'wordpress-popup', 'hustle' ),
			'text'    => $popups,
			'kinds'   => array( 'popup' ),
		),
		'bloom'        => array(
			'name'    => 'Bloom',
			'folders' => array( 'bloom' ),
			'text'    => "Its pop-ups and sign-up forms don't appear or don't work.",
			'kinds'   => array( 'popup', 'form' ),
		),
		'tidio'        => array(
			'name'  => 'Tidio',
			'hosts' => array( 'tidio.co' ),
			'text'  => $chat,
			'kinds' => array( 'chat' ),
		),
		'crisp'        => array(
			'name'  => 'Crisp',
			'hosts' => array( 'crisp.chat' ),
			'text'  => $chat,
			'kinds' => array( 'chat' ),
		),
		'intercom'     => array(
			'name'  => 'Intercom',
			'hosts' => array( 'intercom.io', 'intercomcdn.com' ),
			'text'  => $chat,
			'kinds' => array( 'chat' ),
		),
	);
}

/** Script hosts that never need consent here (fonts, code libraries, anti-spam, payments). */
function consent_kit_harmless_hosts() {
	return array( 'fonts.googleapis.com', 'fonts.gstatic.com', 'ajax.googleapis.com', 'www.gstatic.com', 'code.jquery.com', 'cdnjs.cloudflare.com', 'cdn.jsdelivr.net', 'unpkg.com', 's.w.org', 'challenges.cloudflare.com', 'www.google.com', 'js.stripe.com', 'www.paypal.com', 'use.typekit.net', 'kit.fontawesome.com' );
}

/** Other cookie banners, by the plugin folder they install into and by what they put on the page. */
function consent_kit_other_banners() {
	return array(
		'plugins' => array(
			'complianz-gdpr'              => 'Complianz',
			'complianz-gdpr-premium'      => 'Complianz',
			'cookie-law-info'             => 'CookieYes',
			'cookiebot'                   => 'Cookiebot',
			'iubenda-cookie-law-solution' => 'iubenda',
			'cookie-notice'               => 'Cookie Notice',
			'real-cookie-banner'          => 'Real Cookie Banner',
			'borlabs-cookie'              => 'Borlabs Cookie',
			'gdpr-cookie-compliance'      => 'GDPR Cookie Compliance',
			'cookie-script-com'           => 'Cookie-Script',
			'uk-cookie-consent'           => 'Termly',
			'termly'                      => 'Termly',
		),
		'html'    => array(
			'iubenda.com/cs'         => 'iubenda',
			'cdn.iubenda.com'        => 'iubenda',
			'consent.cookiebot.com'  => 'Cookiebot',
			'cdn-cookieyes.com'      => 'CookieYes',
			'cdn.cookielaw.org'      => 'OneTrust',
			'app.usercentrics.eu'    => 'Usercentrics',
			'tag.goadopt.io'         => 'AdOpt',
			'adopt-website-id'       => 'AdOpt',
			'adopt-injector'         => 'AdOpt',
			'app.termly.io/embed'    => 'Termly',
			'illow.io'               => 'illow',
			'cookie-script.com'      => 'Cookie-Script',
			'cmp.osano.com'          => 'Osano',
			'sdk.privacy-center.org' => 'Didomi',
			'cmplz-cookiebanner'     => 'Complianz',
			'cookie-law-info-bar'    => 'CookieYes',
			'BorlabsCookie'          => 'Borlabs Cookie',
		),
	);
}

/** Ad networks whose ads need a Google-certified (IAB TCF) banner for visitors in the EEA, UK and Switzerland. */
function consent_kit_ad_networks() {
	return array(
		'pagead2.googlesyndication.com'  => 'Google AdSense',
		'adsbygoogle'                    => 'Google AdSense',
		'securepubads.g.doubleclick.net' => 'Google Ad Manager',
		'scripts.mediavine.com'          => 'Mediavine',
		'ezojs.com'                      => 'Ezoic',
		'ezoic.net'                      => 'Ezoic',
		'ads.adthrive.com'               => 'Raptive (AdThrive)',
		'monumetric.com'                 => 'Monumetric',
		'a.pub.network'                  => 'Freestar',
		'c.amazon-adsystem.com'          => 'Amazon Publisher Services',
	);
}

/** Policies hosted by another company: they disappear when that subscription ends. */
function consent_kit_hosted_policy_hosts() {
	return array(
		'iubenda.com/privacy-policy' => 'iubenda',
		'hub.goadopt.io/document'    => 'AdOpt',
		'app.termly.io/policy'       => 'Termly',
		'app.termly.io/document'     => 'Termly',
		'privacypolicies.com/live'   => 'PrivacyPolicies.com',
		'termsfeed.com/live'         => 'TermsFeed',
		'getterms.io'                => 'GetTerms',
	);
}

/* ---------------------------------------------------------------- homepage checks */

/**
 * Read a page's HTML: third-party script hosts, other cookie banners, ad networks, policies hosted
 * elsewhere, and whether a #cookie-settings link is there. Pure function, so the tests can feed it HTML.
 */
function consent_kit_scan_html( $html, $own_host ) {
	$out = array(
		'hosts'           => array(),
		'banners'         => array(),
		'ads'             => array(),
		'hosted_policies' => array(),
		'settings_link'   => false,
	);
	if ( ! is_string( $html ) || '' === $html ) {
		return $out;
	}
	$own_host = strtolower( (string) $own_host );

	// Hosts in script src attributes, and in the code of inline scripts (loaders that add a tag).
	$found = array();
	if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $tag ) {
			if ( preg_match( '#\ssrc\s*=\s*["\']?((?:https?:)?//[^"\'\s>]+)#i', $tag[1], $s ) ) {
				$found[] = wp_parse_url( ( 0 === strpos( $s[1], '//' ) ? 'https:' : '' ) . $s[1], PHP_URL_HOST );
			}
			if ( preg_match( '#type\s*=\s*["\']?application/(ld\+)?json#i', $tag[1] ) ) {
				continue;
			}
			if ( preg_match_all( '#(?:https?:)?//([a-z0-9.-]+\.[a-z]{2,})/#i', $tag[2], $inl ) ) {
				foreach ( $inl[1] as $h ) {
					$found[] = $h;
				}
			}
		}
	}
	foreach ( array_unique( array_filter( array_map( 'strtolower', array_filter( $found ) ) ) ) as $h ) {
		if ( $h === $own_host || in_array( $h, consent_kit_harmless_hosts(), true ) || substr( $h, -strlen( '.' . $own_host ) ) === '.' . $own_host ) {
			continue;
		}
		$out['hosts'][] = $h;
	}
	sort( $out['hosts'] );

	$lists = array(
		'banners'         => consent_kit_other_banners()['html'],
		'ads'             => consent_kit_ad_networks(),
		'hosted_policies' => consent_kit_hosted_policy_hosts(),
	);
	foreach ( $lists as $key => $needles ) {
		foreach ( $needles as $needle => $name ) {
			if ( false !== stripos( $html, $needle ) ) {
				$out[ $key ][] = $name;
			}
		}
		$out[ $key ] = array_values( array_unique( $out[ $key ] ) );
	}
	$out['settings_link'] = (bool) preg_match( '#href\s*=\s*["\'][^"\']*\#cookie-settings["\']#i', $html );
	return $out;
}

/** The page ID of wp.policyPage, which may be an ID or a slug. 0 for a URL or a missing page. */
function consent_kit_policy_page_id( $policy ) {
	if ( is_int( $policy ) || ( is_string( $policy ) && ctype_digit( $policy ) ) ) {
		return (int) $policy;
	}
	if ( is_string( $policy ) && '' !== $policy && ! preg_match( '#^https?://#', $policy ) ) {
		$page = get_page_by_path( $policy );
		return $page ? (int) $page->ID : 0;
	}
	return 0;
}

/** The tracker a host belongs to, or null. */
function consent_kit_tracker_for_host( $host ) {
	foreach ( consent_kit_tracker_library() as $key => $t ) {
		foreach ( $t['hosts'] as $h ) {
			if ( false !== strpos( $host, $h ) ) {
				return array_merge( $t, array( 'key' => $key ) );
			}
		}
	}
	return null;
}

/** Cookie banner plugins that are active on this site. */
function consent_kit_active_banner_plugins() {
	$names = array();
	$map   = consent_kit_other_banners()['plugins'];
	foreach ( array_keys( consent_kit_active_plugin_folders() ) as $dir ) {
		if ( isset( $map[ $dir ] ) ) {
			$names[] = $map[ $dir ];
		}
	}
	return array_values( array_unique( $names ) );
}

/** Folder => main file of every active plugin that has a folder, network-wide ones included. */
function consent_kit_active_plugin_folders() {
	$files = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	$out = array();
	foreach ( $files as $file ) {
		if ( strpos( (string) $file, '/' ) ) {
			$out[ strtok( (string) $file, '/' ) ] = (string) $file;
		}
	}
	return $out;
}

/**
 * Active plugins whose own scripts a wp.block entry holds back, as folder => name. The homepage check
 * leaves the site's own host out, so this is the only place a self-hosted script shows up. An entry
 * matches the way consent_kit_filter_html() matches it, anywhere in the script's address.
 */
function consent_kit_held_plugins( $block ) {
	$out = array();
	foreach ( consent_kit_active_plugin_folders() as $dir => $file ) {
		if ( dirname( plugin_basename( CONSENT_KIT_FILE ) ) === $dir ) {
			continue;
		}
		$url     = plugins_url( $dir . '/' );
		$scripts = array();
		foreach ( consent_kit_visible_plugins() as $v ) {
			if ( in_array( $dir, $v['folders'] ?? array(), true ) ) {
				$scripts = $v['scripts'] ?? array();
			}
		}
		foreach ( $block as $b ) {
			$by_name = false;
			foreach ( $scripts as $script ) {
				$by_name = $by_name || false !== strpos( $script, $b ) || false !== strpos( $b, $script );
			}
			if ( $by_name || false !== strpos( $url, $b ) || false !== strpos( $b, 'plugins/' . $dir . '/' ) || 0 === strpos( $b, $dir . '/' ) ) {
				$data        = get_plugins( '/' . $dir );
				$out[ $dir ] = $data[ basename( $file ) ]['Name'] ?? $dir;
				break;
			}
		}
	}
	return $out;
}

/**
 * What visitors who don't accept go without, in three lists of rows (name, text, kinds, covered).
 * "hidden" is what they no longer see, "unmeasured" is what the site owner no longer counts, and
 * "unknown" is anything held back that the kit doesn't recognise.
 */
function consent_kit_impact( $cfg, $scan ) {
	$out   = array(
		'hidden'     => array(),
		'unmeasured' => array(),
		'unknown'    => array(),
	);
	$block = array_values( array_filter( (array) ( $cfg['wp']['block'] ?? array() ), 'is_string' ) );
	$add   = function ( $where, $key, $name, $text, $kinds = array(), $covered = false ) use ( &$out ) {
		$row = $out[ $where ][ $key ] ?? array(
			'name'    => $name,
			'text'    => '',
			'kinds'   => array(),
			'covered' => $covered,
		);
		if ( false === strpos( $row['text'], $text ) ) {
			$row['text'] = trim( $row['text'] . ' ' . $text );
		}
		$row['kinds']          = array_values( array_unique( array_merge( $row['kinds'], $kinds ) ) );
		$out[ $where ][ $key ] = $row;
	};

	$folders = consent_kit_active_plugin_folders();
	$plugins = consent_kit_held_plugins( $block );
	$visible = consent_kit_visible_plugins();
	$used    = array(); // Block entries that name a plugin on this site, so they are not listed again as hosts.
	foreach ( $block as $b ) {
		if ( consent_kit_held_plugins( array( $b ) ) ) {
			$used[] = $b;
		}
	}
	foreach ( $plugins as $dir => $name ) {
		$known = false;
		foreach ( $visible as $key => $v ) {
			if ( in_array( $dir, $v['folders'] ?? array(), true ) ) {
				$known   = true;
				$covered = isset( $v['coveredBy'], $folders[ $v['coveredBy'] ] );
				$text    = $covered ? 'Convert Pro Consent Fallback shows these visitors a copy of your modal pop-ups that stores nothing. It leaves out slide-ins, info bars, and pop-ups with a form or some display rules, so check yours as a visitor who rejects.' : $v['text'];
				foreach ( $covered ? $block : array() as $b ) {
					if ( false !== strpos( plugins_url( $dir . '/' ), $b ) || false !== strpos( $v['coverNeeds'], $b ) ) {
						$covered = false;
						$text    = $v['text'] . ' Convert Pro Consent Fallback is active but can\'t show its copy, because "' . $b . '" also holds back the pop-up styles. Hold back ' . $v['scripts'][0] . ' instead.';
						break;
					}
				}
				$add( 'hidden', $key, $v['name'], $text, $v['kinds'], $covered );
			}
		}
		if ( ! $known ) {
			$add( 'unknown', $dir, $name, "This plugin's scripts don't run. Anything they show or do on the page stops." );
		}
	}

	foreach ( array_values( array_unique( array_merge( $block, (array) ( $scan['hosts'] ?? array() ) ) ) ) as $h ) {
		$held = in_array( $h, $block, true );
		foreach ( $block as $b ) {
			$held = $held || false !== strpos( $h, $b );
		}
		$t = consent_kit_tracker_for_host( $h );
		if ( $t && $held ) {
			$add( 'unmeasured', $t['key'], $t['name'], $t['impact'] );
			foreach ( $t['hides'] ?? array() as $part => $hide ) {
				if ( false !== strpos( $h, $part ) ) {
					$add( 'hidden', $t['key'], $t['name'], $hide['text'], $hide['kinds'] );
				}
			}
		} elseif ( $t && ! empty( $t['consentMode'] ) ) {
			$add( 'unmeasured', $t['key'], $t['name'], $t['impactConsentMode'] );
		} elseif ( ! $t && $held && ! in_array( $h, $used, true ) ) {
			$known = consent_kit_visible_plugin_for_host( $h );
			if ( $known ) {
				$add( 'hidden', $known['key'], $known['name'], $known['text'], $known['kinds'] );
			} else {
				$add( 'unknown', $h, $h, "Scripts from here don't run. Anything they show or do on the page stops." );
			}
		}
	}
	return $out;
}

/** The pop-up tool or chat widget a script host belongs to, or null. */
function consent_kit_visible_plugin_for_host( $host ) {
	foreach ( consent_kit_visible_plugins() as $key => $v ) {
		foreach ( $v['hosts'] ?? array() as $h ) {
			if ( false !== strpos( $host, $h ) ) {
				return array_merge( $v, array( 'key' => $key ) );
			}
		}
	}
	return null;
}

/**
 * Fetch the homepage from the server and scan it. Kept 12 hours; "Run checks again" refreshes it.
 * A server-side fetch sees the HTML only: cookies that scripts set later need the cookie audit
 * (audit.py) in a real browser.
 */
function consent_kit_scan( $refresh = false ) {
	$scan = get_transient( 'consent_kit_scan' );
	if ( false !== $scan && ! $refresh ) {
		return $scan;
	}
	$url = add_query_arg( 'ck_scan', time(), home_url( '/' ) );
	$r   = wp_remote_get(
		apply_filters( 'consent_kit_scan_url', $url ),
		array(
			'timeout'    => 15,
			'user-agent' => 'Mozilla/5.0 (Consent Kit check)',
		)
	);
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		$scan = array( 'error' => is_wp_error( $r ) ? $r->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r ) );
	} else {
		$scan = consent_kit_scan_html( wp_remote_retrieve_body( $r ), wp_parse_url( home_url(), PHP_URL_HOST ) );
	}
	$scan['checked_at'] = time();
	set_transient( 'consent_kit_scan', $scan, 12 * HOUR_IN_SECONDS );
	return $scan;
}

/**
 * Everything worth telling the admin, worst first. Each item: level (error, warning, info, ok) and text.
 */
function consent_kit_checks( $cfg, $scan ) {
	$items = array();
	$add   = function ( $level, $text ) use ( &$items ) {
		$items[] = array(
			'level' => $level,
			'text'  => $text,
		);
	};

	if ( ! empty( $scan['ads'] ) ) {
		$add( 'error', sprintf( 'This site shows ads from %s. Sites that show ads to visitors in the EEA, UK or Switzerland need a Google-certified (IAB TCF) banner. Keep or install a certified one, and do not use Consent Kit as this site\'s banner.', implode( ', ', $scan['ads'] ) ) );
	}
	$others = array_values( array_unique( array_merge( consent_kit_active_banner_plugins(), (array) ( $scan['banners'] ?? array() ) ) ) );
	if ( $others ) {
		$add( 'warning', sprintf( 'Another cookie banner is on this site (%s). Once Consent Kit is set up, switch the other one off, or visitors see two banners.', implode( ', ', $others ) ) );
	}
	if ( ! empty( $scan['hosted_policies'] ) ) {
		$add( 'warning', sprintf( 'Your site links to policies hosted by %s. They stop working when that subscription ends, so copy them into pages on this site first and link those instead.', implode( ', ', $scan['hosted_policies'] ) ) );
	}

	$block     = (array) ( $cfg['wp']['block'] ?? array() );
	$unhandled = array();
	foreach ( (array) ( $scan['hosts'] ?? array() ) as $host ) {
		$t = consent_kit_tracker_for_host( $host );
		if ( ! $t || ! empty( $t['consentMode'] ) ) {
			continue;
		}
		$held = false;
		foreach ( $block as $b ) {
			$held = $held || false !== strpos( $host, $b );
		}
		if ( ! $held ) {
			$unhandled[] = $t['name'];
		}
	}
	if ( $unhandled ) {
		$add( 'warning', sprintf( 'These trackers load before visitors choose: %s. Turn on "Handle trackers automatically", or tick them under Advanced.', implode( ', ', array_unique( $unhandled ) ) ) );
	}

	$policy_id = consent_kit_policy_page_id( $cfg['wp']['policyPage'] ?? '' );
	if ( empty( $cfg['wp']['policyPage'] ) ) {
		$add( 'warning', 'Choose the policy page the banner links to.' );
	} elseif ( $policy_id && 'publish' !== get_post_status( $policy_id ) ) {
		$add( 'warning', 'The policy page the banner links to is not published.' );
	} elseif ( $policy_id && ! has_shortcode( (string) get_post_field( 'post_content', $policy_id ), 'consent_kit_cookies' ) ) {
		$add( 'info', 'Add the shortcode [consent_kit_cookies] to your cookie policy page. It shows the cookie list below as a table and keeps it up to date.' );
	}

	if ( isset( $scan['error'] ) ) {
		$add( 'info', 'The homepage could not be loaded from the server (' . $scan['error'] . '), so it was not checked. Run the cookie audit instead (audit.py in the Consent Kit repository).' );
	} elseif ( ! empty( $cfg['texts'] ) && empty( $scan['settings_link'] ) ) {
		$add( 'warning', 'No "Cookie settings" link found on the homepage. Add a link to #cookie-settings in the footer, or the shortcode [consent_kit_settings_link], so visitors can change their choice.' );
	}

	if ( ! $items ) {
		$add( 'ok', 'No problems found on the homepage.' );
	}
	return $items;
}

/* ---------------------------------------------------------------- defaults and form handling */

function consent_kit_default_texts() {
	return array(
		'en' => array(
			'message' => 'We use cookies to measure how the site is used. They are only set if you accept.',
			'accept'  => 'Accept',
			'reject'  => 'Reject',
			'link'    => 'Cookie policy',
			'label'   => 'Cookie consent',
		),
		'es' => array(
			'message' => 'Usamos cookies para medir cómo se usa la web. Solo se activan si las aceptas.',
			'accept'  => 'Aceptar',
			'reject'  => 'Rechazar',
			'link'    => 'Política de cookies',
			'label'   => 'Consentimiento de cookies',
		),
	);
}

/** Settings for a site that has none yet, pre-filled from the site itself. */
function consent_kit_default_config() {
	$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$label = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) strtok( preg_replace( '/^www\./', '', $host ), '.' ) ) );
	$name  = substr( (string) $label, 0, 12 ) . '_consent';
	$name  = preg_match( '/^[a-z]/', $name ) ? $name : 'ck_' . $name;
	$lang  = strtolower( substr( get_locale(), 0, 2 ) );
	$texts = consent_kit_default_texts();
	$lang  = isset( $texts[ $lang ] ) ? $lang : 'en';

	// The banner links to the cookie policy if there is a page that looks like one, else the privacy policy.
	$policy  = 0;
	$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
	foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $pg ) {
		if ( preg_match( '/cookie/i', $pg->post_name . ' ' . $pg->post_title ) ) {
			$policy = (int) $pg->ID;
			break;
		}
	}
	if ( ! $policy && $privacy && 'publish' === get_post_status( $privacy ) ) {
		$policy = $privacy;
	}
	$cfg = array(
		'site'         => $host,
		'cookie'       => $name,
		'version'      => 1,
		'maxAgeDays'   => 180,
		'grant'        => array( 'analytics_storage' ),
		'clearCookies' => array( '_ga' ),
		'defaultLang'  => $lang,
		'texts'        => array( $lang => $texts[ $lang ] ),
		'theme'        => consent_kit_theme_colours(),
		'zIndex'       => 99999,
		'respectGpc'   => true,
		'wp'           => array(
			'policyPage'       => $policy ? $policy : '',
			'auto'             => true,
			'log'              => true,
			'logRetentionDays' => 1095,
		),
	);
	return consent_kit_auto_apply( $cfg, get_transient( 'consent_kit_scan' ) );
}

/**
 * What "automatic" decides from the homepage check, the way CookieYes and Complianz fill in a new site:
 * every recognised tracker found is held back until Accept (Google tags wait through Consent Mode),
 * Accept allows analytics and, if Google Ads is on the site, the advertising signals too, Reject
 * deletes those trackers' cookies, the cookie list gets a row for each, and the legal pages are kept
 * out of search results. Trackers are only ever added here, never removed: the check sees the homepage
 * only, and a tracker on another page must not be let through because the homepage lost it.
 */
function consent_kit_auto_apply( $cfg, $scan ) {
	$hosts = (array) ( is_array( $scan ) ? ( $scan['hosts'] ?? array() ) : array() );
	$block = (array) ( $cfg['wp']['block'] ?? array() );
	$grant = array( 'analytics_storage' );
	$clear = array( '_ga' );
	$seen  = array();
	foreach ( array_merge( $hosts, $block ) as $h ) {
		$t = consent_kit_tracker_for_host( $h );
		if ( ! $t ) {
			continue;
		}
		if ( empty( $t['consentMode'] ) && ! in_array( $h, $block, true ) ) {
			$block[] = $h;
		}
		if ( 'google-ads' === $t['key'] ) {
			$grant = array_merge( $grant, array( 'ad_storage', 'ad_user_data', 'ad_personalization' ) );
		}
		if ( empty( $seen[ $t['key'] ] ) ) {
			foreach ( $t['cookies'] as $c ) {
				$clear[] = preg_replace( '/<ID>$/', '', $c[0] );
			}
			$seen[ $t['key'] ] = true;
		}
	}
	$cfg['wp']['block'] = array_values( array_unique( $block ) );
	$cfg['grant']       = array_values( array_unique( $grant ) );
	// Names are prefixes on Reject, so _ga_ adds nothing once _ga is there.
	$names = array();
	foreach ( array_merge( (array) ( $cfg['clearCookies'] ?? array() ), $clear ) as $c ) {
		$covered = false;
		foreach ( $names as $n ) {
			$covered = $covered || 0 === strpos( $c, $n );
		}
		if ( ! $covered && '' !== $c ) {
			$names[] = $c;
		}
	}
	$cfg['clearCookies']  = $names;
	$cfg['wp']['cookies'] = consent_kit_suggest_cookies( $cfg, $hosts );

	$legal = (array) ( $cfg['wp']['legalPages'] ?? array() );
	foreach ( array( consent_kit_policy_page_id( $cfg['wp']['policyPage'] ?? '' ), (int) get_option( 'wp_page_for_privacy_policy' ) ) as $id ) {
		$uri = $id ? get_page_uri( $id ) : '';
		if ( $uri && ! in_array( $uri, $legal, true ) ) {
			$legal[] = $uri;
		}
	}
	$cfg['wp']['legalPages'] = $legal;
	if ( ! $cfg['wp']['cookies'] ) {
		unset( $cfg['wp']['cookies'] );
	}
	return $cfg;
}

/** The theme settings the form shows, in order. */
function consent_kit_theme_fields() {
	return array(
		'bg'            => 'Background',
		'fg'            => 'Text',
		'border'        => 'Border',
		'link'          => 'Links',
		'button'        => 'Button border and text',
		'buttonBg'      => 'Button background',
		'buttonHoverBg' => 'Button background on hover',
		'radius'        => 'Corner rounding (for example 8px)',
	);
}

/** The chosen items, with those already saved first and in their saved order, so a save changes nothing it need not. */
function consent_kit_keep_order( $chosen, $saved ) {
	$kept = array_values( array_intersect( $saved, $chosen ) );
	return array_values( array_merge( $kept, array_diff( $chosen, $kept ) ) );
}

/** Lines of a textarea as a clean list. */
function consent_kit_lines( $text ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $text ) ) ) );
}

/**
 * Turn the submitted form into a settings array, starting from the current settings so keys the form
 * does not show (shadow, maxWidth and so on) are kept. Not validated here: consent_kit_validate() does that.
 */
function consent_kit_settings_from_post( $p, $current ) {
	$cfg = $current ? $current : consent_kit_default_config();
	$p   = is_array( $p ) ? $p : array();

	if ( empty( $current ) && isset( $p['cookie'] ) ) {
		$cfg['cookie'] = sanitize_key( $p['cookie'] );
	}
	if ( ! empty( $p['auto'] ) ) {
		$cfg['wp']['auto'] = true;
	} elseif ( isset( $cfg['wp']['auto'] ) ) {
		$cfg['wp']['auto'] = false;
	}
	if ( ! empty( $current ) && ! empty( $p['askAgain'] ) ) {
		$cfg['version'] = (int) $current['version'] + 1;
	}

	$texts = array();
	foreach ( (array) ( $p['texts'] ?? array() ) as $lang => $t ) {
		if ( ! empty( $t['remove'] ) ) {
			continue;
		}
		$texts[ sanitize_key( $lang ) ] = array_map( 'sanitize_text_field', array_intersect_key( (array) $t, array_flip( array( 'message', 'accept', 'reject', 'link', 'label' ) ) ) );
	}
	$new = isset( $p['newLang'] ) ? sanitize_key( $p['newLang'] ) : '';
	if ( preg_match( '/^[a-z]{2}$/', $new ) && ! isset( $texts[ $new ] ) ) {
		$defaults      = consent_kit_default_texts();
		$texts[ $new ] = $defaults[ $new ] ?? array_fill_keys( array( 'message', 'accept', 'reject', 'link', 'label' ), '' );
	}
	$cfg['texts']       = $texts;
	$cfg['defaultLang'] = isset( $p['defaultLang'] ) && isset( $texts[ $p['defaultLang'] ] ) ? sanitize_key( $p['defaultLang'] ) : (string) array_key_first( $texts );

	$url    = isset( $p['policyUrl'] ) ? esc_url_raw( trim( (string) $p['policyUrl'] ) ) : '';
	$picked = empty( $p['policyPage'] ) ? 0 : (int) $p['policyPage'];
	$before = $cfg['wp']['policyPage'] ?? '';
	if ( $url ) {
		$cfg['wp']['policyPage'] = $url;
	} elseif ( $picked && is_string( $before ) && ! is_numeric( $before ) && consent_kit_policy_page_id( $before ) === $picked ) {
		$cfg['wp']['policyPage'] = $before; // Same page, saved as a slug by configure.py: keep it as it is.
	} else {
		$cfg['wp']['policyPage'] = $picked ? $picked : '';
	}

	$legal = array();
	foreach ( (array) ( $p['legal'] ?? array() ) as $id ) {
		$uri = get_page_uri( (int) $id );
		if ( $uri ) {
			$legal[] = $uri;
		}
	}
	$cfg['wp']['legalPages'] = consent_kit_keep_order( $legal, (array) ( $cfg['wp']['legalPages'] ?? array() ) );

	$block              = array_merge( array_map( 'sanitize_text_field', (array) ( $p['block'] ?? array() ) ), consent_kit_lines( sanitize_textarea_field( $p['blockExtra'] ?? '' ) ) );
	$cfg['wp']['block'] = consent_kit_keep_order( array_values( array_unique( $block ) ), (array) ( $cfg['wp']['block'] ?? array() ) );

	$cfg['grant']        = array_values( array_map( 'sanitize_key', (array) ( $p['grant'] ?? array() ) ) );
	$cfg['clearCookies'] = consent_kit_lines( sanitize_text_field( $p['clearCookies'] ?? '' ) );

	$cookies = array();
	foreach ( (array) ( $p['cookies'] ?? array() ) as $row ) {
		$row = array_map( 'sanitize_text_field', array_intersect_key( (array) $row, array_flip( array( 'name', 'provider', 'purpose', 'duration' ) ) ) );
		if ( '' !== trim( $row['name'] ?? '' ) ) {
			$cookies[] = array_merge( array_fill_keys( array( 'name', 'provider', 'purpose', 'duration' ), '' ), $row );
		}
	}
	// No rows and none before: leave the key out, so settings pushed by configure.py stay identical.
	if ( $cookies || isset( $cfg['wp']['cookies'] ) ) {
		$cfg['wp']['cookies'] = $cookies;
	}

	foreach ( array_keys( consent_kit_theme_fields() ) as $k ) {
		$v = isset( $p['theme'][ $k ] ) ? trim( sanitize_text_field( $p['theme'][ $k ] ) ) : '';
		if ( '' === $v ) {
			unset( $cfg['theme'][ $k ] );
		} else {
			$cfg['theme'][ $k ] = $v;
		}
	}

	if ( isset( $p['site'] ) ) {
		$site = sanitize_text_field( $p['site'] );
		if ( '' === $site ) {
			unset( $cfg['site'] );
		} else {
			$cfg['site'] = $site;
		}
	}
	$cfg['maxAgeDays']             = isset( $p['maxAgeDays'] ) ? (int) $p['maxAgeDays'] : $cfg['maxAgeDays'];
	$cfg['respectGpc']             = ! empty( $p['respectGpc'] );
	$cfg['zIndex']                 = isset( $p['zIndex'] ) ? (int) $p['zIndex'] : $cfg['zIndex'];
	$cfg['hideWhileOpen']          = consent_kit_lines( sanitize_textarea_field( $p['hideWhileOpen'] ?? '' ) );
	$cfg['wp']['log']              = ! empty( $p['log'] );
	$cfg['wp']['logRetentionDays'] = isset( $p['logRetentionDays'] ) ? (int) $p['logRetentionDays'] : 1095;
	$cfg['wp']['allowedOrigins']   = consent_kit_lines( sanitize_textarea_field( $p['allowedOrigins'] ?? '' ) );
	return $cfg;
}

/**
 * Cookie rows for the trackers that are held back or found, added to the rows already there. Rows the
 * admin edited are kept as they are. $hosts defaults to what the last homepage check found.
 */
function consent_kit_suggest_cookies( $cfg, $hosts = null ) {
	$rows  = (array) ( $cfg['wp']['cookies'] ?? array() );
	$have  = array_column( $rows, 'name' );
	$hosts = array_merge( (array) ( $cfg['wp']['block'] ?? array() ), (array) ( null === $hosts ? ( consent_kit_scan()['hosts'] ?? array() ) : $hosts ) );
	$seen  = array();
	foreach ( $hosts as $h ) {
		$t = consent_kit_tracker_for_host( $h );
		if ( ! $t || isset( $seen[ $t['key'] ] ) ) {
			continue;
		}
		$seen[ $t['key'] ] = true;
		foreach ( $t['cookies'] as $c ) {
			$name = str_replace( '<ID>', '*', $c[0] ); // _ga_<ID> is shown as _ga_*, as cookie policies usually write it.
			if ( ! in_array( $name, $have, true ) ) {
				$rows[] = array(
					'name'     => $name,
					'provider' => $t['name'],
					'purpose'  => $t['purpose'],
					'duration' => $c[1],
				);
				$have[] = $name;
			}
		}
	}
	return $rows;
}

/** Colours from a block theme's global styles, resolved to plain values. Empty for classic themes. */
function consent_kit_theme_colours() {
	if ( ! function_exists( 'wp_get_global_styles' ) || ! wp_is_block_theme() ) {
		return array();
	}
	$styles  = wp_get_global_styles();
	$palette = array();
	foreach ( (array) wp_get_global_settings( array( 'color', 'palette' ) ) as $origin ) {
		foreach ( (array) $origin as $c ) {
			if ( isset( $c['slug'], $c['color'] ) ) {
				$palette[ $c['slug'] ] = $c['color'];
			}
		}
	}
	$resolve = function ( $v ) use ( $palette ) {
		if ( ! is_string( $v ) || '' === $v ) {
			return '';
		}
		if ( preg_match( '#var\(--wp--preset--color--([a-z0-9-]+)\)|var:preset\|color\|([a-z0-9-]+)#', $v, $m ) ) {
			$slug = '' !== $m[1] ? $m[1] : ( $m[2] ?? '' );
			return $palette[ $slug ] ?? '';
		}
		return preg_match( '/^[#a-zA-Z0-9(),.%\s-]{1,80}$/', $v ) ? $v : '';
	};
	$out     = array(
		'bg'       => $resolve( $styles['color']['background'] ?? '' ),
		'fg'       => $resolve( $styles['color']['text'] ?? '' ),
		'link'     => $resolve( $styles['elements']['link']['color']['text'] ?? '' ),
		'button'   => $resolve( $styles['elements']['button']['color']['background'] ?? '' ),
		'buttonBg' => $resolve( $styles['color']['background'] ?? '' ),
	);
	if ( '' !== $out['fg'] ) {
		$out['border'] = $out['fg'];
	}
	return array_filter( $out );
}

function consent_kit_settings_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => CONSENT_KIT_PAGE ), $args ), admin_url( 'options-general.php' ) );
}

/** A draft (settings the admin has not saved yet) and the message to show with it, per user. */
function consent_kit_draft( $set = null, $message = null ) {
	$key = 'consent_kit_draft_' . get_current_user_id();
	if ( null !== $set ) {
		set_transient(
			$key,
			array(
				'cfg'     => $set,
				'message' => $message,
			),
			HOUR_IN_SECONDS
		);
		return null;
	}
	$d = get_transient( $key );
	delete_transient( $key );
	return is_array( $d ) ? $d : null;
}

add_action(
	'admin_post_consent_kit_save',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'consent_kit_save' );
		$current = get_option( CONSENT_KIT_OPTION );
		$current = is_array( $current ) ? $current : array();
		$post    = isset( $_POST['ck'] ) && is_array( $_POST['ck'] ) ? wp_unslash( $_POST['ck'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized in consent_kit_settings_from_post() and the result is checked by consent_kit_validate().
		$cfg     = consent_kit_settings_from_post( $post, $current );
		$do      = isset( $_POST['ck_do'] ) ? sanitize_key( wp_unslash( $_POST['ck_do'] ) ) : 'save';
		if ( ! empty( $cfg['wp']['auto'] ) ) {
			$cfg = consent_kit_auto_apply( $cfg, consent_kit_scan() );
		}

		if ( 'match_theme' === $do ) {
			$colours      = consent_kit_theme_colours();
			$cfg['theme'] = array_merge( (array) $cfg['theme'], $colours );
			consent_kit_draft( $cfg, $colours ? array( 'info', 'Colours filled in from your theme. Check them and save.' ) : array( 'warning', 'Your theme does not share its colours with WordPress (it is not a block theme), so pick them by hand.' ) );
		} elseif ( 'suggest_cookies' === $do ) {
			$cfg['wp']['cookies'] = consent_kit_suggest_cookies( $cfg );
			consent_kit_draft( $cfg, array( 'info', 'Cookies filled in from the trackers found. Check names and durations against the cookie audit, then save.' ) );
		} else {
			$clean = consent_kit_validate( $cfg );
			if ( is_wp_error( $clean ) ) {
				consent_kit_draft( $cfg, array( 'error', 'Not saved. ' . $clean->get_error_message() ) );
			} else {
				$caches  = consent_kit_store( $clean );
				$changed = $current && ( $current['texts'] !== $clean['texts'] || $current['wp']['block'] !== $clean['wp']['block'] || $current['grant'] !== $clean['grant'] );
				$msg     = 'Settings saved.' . ( $caches ? ' Page cache cleared (' . implode( ', ', $caches ) . ').' : '' );
				if ( $current && $clean['version'] > $current['version'] ) {
					$msg .= ' Every visitor will be asked again (policy version ' . (int) $clean['version'] . ').';
				} elseif ( $changed ) {
					$msg .= ' You changed the wording or trackers. If visitors should be asked again, tick "Ask everyone again" and save.';
				}
				set_transient( 'consent_kit_notice_' . get_current_user_id(), array( 'success', $msg ), 60 );
				delete_transient( 'consent_kit_draft_' . get_current_user_id() );
			}
		}
		wp_safe_redirect( consent_kit_settings_url() );
		exit;
	}
);

add_action(
	'admin_post_consent_kit_rescan',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'consent_kit_rescan' );
		$scan    = consent_kit_scan( true );
		$current = get_option( CONSENT_KIT_OPTION );
		if ( is_array( $current ) && ! empty( $current['wp']['auto'] ) && empty( $scan['error'] ) ) {
			$clean = consent_kit_validate( consent_kit_auto_apply( $current, $scan ) );
			if ( ! is_wp_error( $clean ) && $clean['wp']['block'] !== $current['wp']['block'] ) {
				consent_kit_store( $clean );
				$added = array_diff( $clean['wp']['block'], $current['wp']['block'] );
				set_transient( 'consent_kit_notice_' . get_current_user_id(), array( 'warning', 'New trackers found and now held back until Accept: ' . implode( ', ', $added ) . '. Your policy should mention them; then tick "Ask everyone again" and save.' ), 60 );
			}
		}
		wp_safe_redirect( consent_kit_settings_url() );
		exit;
	}
);

/* ---------------------------------------------------------------- the page */

/** Where the banner stands, with the names of anything visitors who don't accept stop seeing. */
function consent_kit_status_line( $current, $impact ) {
	$old = consent_kit_old_plugin();
	if ( $old ) {
		return array( 'warning', 'Paused: deactivate ' . $old . ' first, so visitors do not get two cookie banners.' );
	}
	if ( ! $current ) {
		$status = array( 'info', "Not set up yet. Everything below was filled in from your site. Check the wording and what visitors who don't accept will miss, then save to put the banner live." );
	} else {
		$status = array( 'success', 'The banner is live (policy version ' . (int) $current['version'] . ').' );
	}
	$names = array();
	foreach ( $impact['hidden'] as $row ) {
		if ( ! $row['covered'] ) {
			$names[] = $row['name'];
		}
	}
	if ( $names ) {
		$last       = array_pop( $names );
		$status[1] .= ' ' . ( $names ? implode( ', ', $names ) . ' and ' . $last . ' stay' : $last . ' stays' ) . " hidden from visitors who don't accept.";
		$status[2]  = array( '#ck-impact', 'See what they miss' );
	}
	return $status;
}

function consent_kit_notice_html( $level, $text, $link = null ) {
	$class = array(
		'error'   => 'notice-error',
		'warning' => 'notice-warning',
		'success' => 'notice-success',
		'ok'      => 'notice-success',
		'info'    => 'notice-info',
	);
	return '<div class="notice inline ' . esc_attr( $class[ $level ] ?? 'notice-info' ) . '"><p>' . esc_html( $text ) . ( $link ? ' <a href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a>' : '' ) . '</p></div>';
}

/** The homepage checks as one card, a line per finding. */
function consent_kit_checks_card( $items, $scan ) {
	$icons = array(
		'error'   => array( 'dismiss', 'Problem' ),
		'warning' => array( 'warning', 'To do' ),
		'info'    => array( 'info', 'Tip' ),
		'ok'      => array( 'yes-alt', 'OK' ),
	);
	echo '<h2>Checks</h2><div class="ck-card"><ul class="ck-checks">';
	foreach ( $items as $item ) {
		$icon = $icons[ $item['level'] ] ?? $icons['info'];
		echo '<li class="' . esc_attr( 'ck-' . $item['level'] ) . '"><span class="dashicons dashicons-' . esc_attr( $icon[0] ) . '" aria-hidden="true"></span><span><span class="screen-reader-text">' . esc_html( $icon[1] ) . '. </span>' . esc_html( $item['text'] ) . '</span></li>';
	}
	echo '</ul><p class="ck-foot"><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=consent_kit_rescan' ), 'consent_kit_rescan' ) ) . '">Run checks again</a> <span class="description">Last checked ' . esc_html( isset( $scan['checked_at'] ) ? human_time_diff( (int) $scan['checked_at'] ) . ' ago' : 'never' ) . '. Homepage only. The cookie audit (audit.py in the Consent Kit repository) covers other pages.</span></p></div>';
}

/** Rows of one part of the "won't get" card. */
function consent_kit_impact_rows( $rows ) {
	echo '<ul class="ck-rows">';
	foreach ( $rows as $row ) {
		echo '<li' . ( $row['covered'] ? ' class="ck-covered"' : '' ) . '><strong>' . esc_html( $row['name'] ) . '</strong><span>' . ( $row['covered'] ? '<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' : '' ) . esc_html( $row['text'] ) . '</span></li>';
	}
	echo '</ul>';
}

/** What visitors who don't accept go without, next to the Save button that puts the banner live. */
function consent_kit_impact_card( $cfg, $impact ) {
	echo '<div class="ck-card" id="ck-impact"><h3>What visitors who don\'t accept won\'t get</h3><p class="description">This covers everyone who clicks Reject or ignores the banner. It all starts as soon as they accept.</p>';

	$tips    = array(
		'popup' => 'For pop-ups, show these visitors a version that stores nothing in their browser.',
		'form'  => "For forms, use one that your own site serves and that doesn't track visitors.",
		'chat'  => 'For chat, show a link to your contact page, so they can still reach you.',
	);
	$covered = array_filter( $impact['hidden'], fn( $row ) => $row['covered'] );
	$missing = array_filter( $impact['hidden'], fn( $row ) => ! $row['covered'] );
	if ( $missing ) {
		echo '<div class="ck-part ck-part-hidden"><h4>They won\'t see</h4>';
		consent_kit_impact_rows( $missing );
		echo '<details><summary>How to keep something in their place</summary><ul class="ul-disc">';
		foreach ( array_intersect_key( $tips, array_flip( array_merge( ...array_values( array_column( $missing, 'kinds' ) ) ) ) ) as $tip ) {
			echo '<li>' . esc_html( $tip ) . '</li>';
		}
		echo '</ul><p>Keep the originals held back if they track visitors or set cookies.</p></details></div>';
	}
	if ( $covered ) {
		echo '<div class="ck-part"><h4>Already covered</h4>';
		consent_kit_impact_rows( $covered );
		echo '</div>';
	}
	if ( $impact['unmeasured'] ) {
		echo '<div class="ck-part"><h4>You won\'t measure</h4>';
		consent_kit_impact_rows( $impact['unmeasured'] );
		echo '</div>';
	}
	if ( $impact['unknown'] ) {
		echo '<div class="ck-part"><h4>Check these yourself</h4>';
		consent_kit_impact_rows( $impact['unknown'] );
		echo '</div>';
	}
	if ( ! array_filter( $impact ) ) {
		echo '<p>Nothing is held back right now, so they get the same site as everyone else.</p>';
	}

	$signals = array(
		'analytics_storage'  => 'analytics',
		'ad_storage'         => 'advertising cookies',
		'ad_user_data'       => 'ad data to Google',
		'ad_personalization' => 'personalised ads',
	);
	$granted = array_intersect_key( $signals, array_flip( (array) $cfg['grant'] ) );
	$rows    = array(
		'Scripts held back'   => implode( ', ', (array) ( $cfg['wp']['block'] ?? array() ) ),
		'Google may use'      => $granted ? implode( ', ', $granted ) . ', after Accept' : '',
		'Reject deletes'      => implode( ', ', (array) $cfg['clearCookies'] ),
		'In the cookie table' => (int) count( (array) ( $cfg['wp']['cookies'] ?? array() ) ) . ' cookies',
	);
	echo '<details><summary>Technical details</summary><ul class="ck-rows">';
	foreach ( $rows as $label => $value ) {
		echo '<li><strong>' . esc_html( $label ) . '</strong><span>' . esc_html( '' === $value ? 'none' : $value ) . '</span></li>';
	}
	echo '</ul></details></div>';
}

/** Settings > Consent Kit, with its tabs. */
function consent_kit_options_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tabs = array(
		'settings' => 'Settings',
		'log'      => 'Consent log',
		'versions' => 'Banner versions',
	);
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which tab to show.
	$tab  = isset( $tabs[ $tab ] ) ? $tab : 'settings';
	echo '<div class="wrap"><h1>Consent Kit</h1><nav class="nav-tab-wrapper">';
	foreach ( $tabs as $key => $label ) {
		echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( consent_kit_settings_url( array( 'tab' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '</nav>';
	if ( 'log' === $tab ) {
		consent_kit_admin_page();
	} elseif ( 'versions' === $tab ) {
		consent_kit_versions_page();
	} else {
		consent_kit_settings_page();
	}
	echo '</div>';
}

function consent_kit_versions_page() {
	$history = get_option( 'consent_kit_banner_history', array() );
	echo '<p>What the banner said for each policy version, so a consent ID in the log can be matched to the wording that visitor saw. A new row is added when the wording, the signals granted on Accept or the policy page change.</p>';
	if ( ! $history ) {
		echo '<p>No versions yet. The first one is recorded when settings are saved.</p>';
		return;
	}
	echo '<h2>What the banner said, by policy version</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>Saved (UTC)</th><th>Version</th><th>Grants</th><th>Wording</th></tr></thead><tbody>';
	foreach ( array_reverse( $history ) as $h ) {
		$words = array();
		foreach ( $h['texts'] as $lang => $t ) {
			$words[] = '<strong>' . esc_html( $lang ) . '</strong> ' . esc_html( $t['message'] ) . ' [' . esc_html( $t['reject'] ) . '] [' . esc_html( $t['accept'] ) . ']';
		}
		echo '<tr><td>' . esc_html( $h['saved_at'] ) . '</td><td>' . (int) $h['version'] . '</td><td>' . esc_html( implode( ', ', $h['grant'] ) ) . '</td><td>' . wp_kses_post( implode( '<br>', $words ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/** One text input row in a form table. */
function consent_kit_field( $label, $name, $value, $help = '', $attrs = '' ) {
	echo '<tr><th scope="row"><label for="' . esc_attr( 'ck-' . md5( $name ) ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="regular-text" id="' . esc_attr( 'ck-' . md5( $name ) ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . $attrs . '>' . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is a fixed string from this file, never user input.
}

function consent_kit_settings_page() {
	$current = get_option( CONSENT_KIT_OPTION );
	$current = is_array( $current ) ? $current : array();
	$scan    = consent_kit_scan();
	$draft   = consent_kit_draft();
	$cfg     = $draft ? $draft['cfg'] : ( $current ? $current : consent_kit_default_config() );
	$notice  = get_transient( 'consent_kit_notice_' . get_current_user_id() );
	delete_transient( 'consent_kit_notice_' . get_current_user_id() );

	if ( is_array( $notice ) ) {
		echo consent_kit_notice_html( $notice[0], $notice[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by consent_kit_notice_html(), which escapes.
	}
	if ( $draft && is_array( $draft['message'] ) ) {
		echo consent_kit_notice_html( $draft['message'][0], $draft['message'][1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by consent_kit_notice_html(), which escapes.
	}
	$impact = consent_kit_impact( $cfg, $scan );
	$status = consent_kit_status_line( $current, $impact );
	echo consent_kit_notice_html( $status[0], $status[1], $status[2] ?? null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by consent_kit_notice_html(), which escapes.
	consent_kit_checks_card( consent_kit_checks( $cfg, $scan ), $scan );

	$pages = get_pages(
		array(
			'post_status' => 'publish',
			'sort_column' => 'post_title',
		)
	);
	$block = (array) ( $cfg['wp']['block'] ?? array() );
	$auto  = ! empty( $cfg['wp']['auto'] );
	$texts = (array) $cfg['texts'];
	$multi = count( $texts ) > 1;
	// What the banner uses when a colour is empty (consent-kit.js).
	$colour_defaults = array(
		'bg'            => '#fff',
		'fg'            => '#222',
		'border'        => '#222',
		'link'          => 'same as text',
		'button'        => 'same as text',
		'buttonBg'      => '#fff',
		'buttonHoverBg' => 'same as button background',
		'radius'        => '8px',
	);
	$theme_fields    = consent_kit_theme_fields();
	$main_colours    = array( 'bg', 'fg', 'buttonBg' );
	?>
	<style>
		.ck-adv > summary { cursor: pointer; font-size: 1.3em; font-weight: 600; margin: 2em 0 .5em; }
		.ck-card { background: #fff; border: 1px solid #c3c4c7; padding: 16px 20px; margin: 12px 0 20px; }
		.ck-card > h3, .ck-card h4 { margin: 0 0 6px; }
		.ck-card > details, .ck-part { margin-top: 18px; }
		.ck-card summary { cursor: pointer; color: #2271b1; }
		.ck-card details > ul { margin-top: 10px; }
		.ck-part-hidden { border-left: 4px solid #dba617; background: #fcf9e8; padding: 12px 16px; }
		.ck-rows, .ck-checks { margin: 0; }
		.ck-rows li { display: grid; grid-template-columns: 220px 1fr; gap: 2px 16px; margin: 0; padding: 5px 0; }
		.ck-rows li > * { min-width: 0; overflow-wrap: anywhere; }
		.ck-checks li { display: flex; gap: 10px; margin: 0 0 10px; }
		.ck-foot { margin: 14px 0 0; }
		.ck-error .dashicons { color: #d63638; }
		.ck-warning .dashicons { color: #bd8600; }
		.ck-info .dashicons { color: #2271b1; }
		.ck-ok .dashicons, .ck-covered .dashicons { color: #008a20; }
		@media (max-width: 782px) { .ck-rows li { grid-template-columns: 1fr; } }
	</style>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="consent_kit_save">
		<?php wp_nonce_field( 'consent_kit_save' ); ?>

		<h2>Banner</h2>
		<p class="description">Say which kinds of cookies the site uses and that they are only set if the visitor accepts. Accept and Reject are shown side by side with the same style.</p>
		<?php foreach ( $texts as $lang => $t ) : ?>
			<?php if ( $multi ) : ?>
				<h3><?php echo esc_html( 'Language: ' . $lang ); ?></h3>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="<?php echo esc_attr( 'ck-msg-' . $lang ); ?>">Message</label></th><td><textarea class="large-text" rows="2" id="<?php echo esc_attr( 'ck-msg-' . $lang ); ?>" name="<?php echo esc_attr( 'ck[texts][' . $lang . '][message]' ); ?>"><?php echo esc_textarea( $t['message'] ?? '' ); ?></textarea></td></tr>
				<?php
				consent_kit_field( 'Accept button', 'ck[texts][' . $lang . '][accept]', $t['accept'] ?? '' );
				consent_kit_field( 'Reject button', 'ck[texts][' . $lang . '][reject]', $t['reject'] ?? '' );
				consent_kit_field( 'Policy link text', 'ck[texts][' . $lang . '][link]', $t['link'] ?? '' );
				?>
			</table>
		<?php endforeach; ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="ck-policy">Policy page</label></th><td>
				<?php
				$policy = $cfg['wp']['policyPage'] ?? '';
				wp_dropdown_pages(
					array(
						'name'              => 'ck[policyPage]',
						'id'                => 'ck-policy',
						'selected'          => (int) consent_kit_policy_page_id( $policy ),
						'show_option_none'  => '(choose a page)',
						'option_none_value' => '',
					)
				);
				?>
				<p class="description">The page the banner links to: your cookie policy, or your privacy policy if it covers cookies. Add <code>[consent_kit_cookies]</code> to it for an up-to-date cookie table, and <code>[consent_kit_settings_link]</code> to your footer so visitors can change their choice.</p>
			</td></tr>
			<?php
			foreach ( $main_colours as $k ) {
				consent_kit_field( $theme_fields[ $k ], 'ck[theme][' . $k . ']', $cfg['theme'][ $k ] ?? '', '', 'placeholder="' . esc_attr( 'Default: ' . $colour_defaults[ $k ] ) . '"' );
			}
			?>
		</table>
		<p><button type="submit" class="button" name="ck_do" value="match_theme">Match my site</button> <span class="description">Takes the colours from a block theme. More colours are under Advanced.</span></p>

		<h2>Trackers</h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row">Automatic</th><td>
				<label><input type="checkbox" name="ck[auto]" value="1" <?php checked( $auto ); ?>> Handle trackers automatically (recommended)</label>
				<p class="description">Every tracker found on the homepage waits until the visitor accepts. Checked each time you save or run the checks.</p>
			</td></tr>
		</table>
		<?php consent_kit_impact_card( $cfg, $impact ); ?>

		<?php if ( $current ) : ?>
			<p><label><input type="checkbox" name="ck[askAgain]" value="1"> Ask everyone again. Use this after adding a tracker or changing what the cookies are for.</label></p>
		<?php endif; ?>
		<p><button type="submit" class="button button-primary" name="ck_do" value="save">Save settings</button></p>

		<details class="ck-adv" <?php echo $draft && is_array( $draft['message'] ) && 'error' === $draft['message'][0] ? 'open' : ''; ?>>
			<summary>Advanced</summary>

			<h3>Trackers, one by one</h3>
			<p class="description">Scripts from ticked hosts do not run, and set no cookies, until the visitor accepts. Google Analytics and Google Ads follow Google Consent Mode, which this banner sets to denied until Accept; tick them only to hold them back completely. While "Automatic" is on, every recognised tracker found stays ticked.</p>
			<table class="form-table" role="presentation"><tr><th scope="row">Found on your homepage</th><td>
				<?php
				$hosts = array_values( array_unique( array_merge( (array) ( $scan['hosts'] ?? array() ), $block ) ) );
				if ( ! $hosts ) {
					echo '<p>No third-party scripts found on the homepage.</p>';
				}
				foreach ( $hosts as $h ) {
					$t = consent_kit_tracker_for_host( $h );
					$v = $t ? null : consent_kit_visible_plugin_for_host( $h );
					$p = $t || $v ? array() : consent_kit_held_plugins( array( $h ) );
					if ( $t ) {
						$name = $t['name'] . ( ! empty( $t['consentMode'] ) ? ' (Consent Mode)' : '' );
					} elseif ( $v ) {
						$name = $v['name'];
					} else {
						$name = $p ? implode( ', ', $p ) . ' (plugin on this site)' : 'Not recognised';
					}
					echo '<label style="display:block;margin:4px 0"><input type="checkbox" name="ck[block][]" value="' . esc_attr( $h ) . '" ' . checked( in_array( $h, $block, true ), true, false ) . '> <code>' . esc_html( $h ) . '</code> ' . esc_html( $name ) . '</label>';
				}
				?>
			</td></tr>
			<tr><th scope="row"><label for="ck-block-extra">Other hosts</label></th><td><textarea class="regular-text" rows="3" id="ck-block-extra" name="ck[blockExtra]"></textarea><p class="description">One per line, for scripts that only load on some pages.</p></td></tr>
			<tr><th scope="row">On Accept, allow</th><td>
				<?php
				$signal_labels = array(
					'analytics_storage'  => 'Analytics (analytics_storage)',
					'ad_storage'         => 'Advertising cookies (ad_storage)',
					'ad_user_data'       => 'Sending user data to Google for ads (ad_user_data)',
					'ad_personalization' => 'Personalised ads (ad_personalization)',
				);
				foreach ( $signal_labels as $k => $label ) {
					echo '<label style="display:block"><input type="checkbox" name="ck[grant][]" value="' . esc_attr( $k ) . '" ' . checked( in_array( $k, (array) $cfg['grant'], true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
				}
				?>
				<p class="description">Google Consent Mode signals. The advertising ones are only needed if the site runs Google Ads remarketing or conversion tracking.</p>
			</td></tr>
			<?php consent_kit_field( 'Delete on Reject', 'ck[clearCookies]', implode( ', ', (array) $cfg['clearCookies'] ), 'Cookie names or prefixes, separated by commas. _ga covers all Google Analytics cookies.' ); ?>
			</table>

			<h3>Cookie table</h3>
			<p class="description">The cookies set after a visitor accepts, shown by <code>[consent_kit_cookies]</code> on your policy page. Empty a row's cookie name to remove it.</p>
			<table class="widefat striped" style="max-width:1000px">
				<thead><tr><th>Cookie</th><th>Provider</th><th>Purpose</th><th>Duration</th></tr></thead>
				<tbody>
				<?php
				$rows = array_merge( (array) ( $cfg['wp']['cookies'] ?? array() ), array_fill( 0, 2, array() ) );
				foreach ( $rows as $i => $row ) {
					echo '<tr>';
					foreach ( array( 'name', 'provider', 'purpose', 'duration' ) as $k ) {
						echo '<td><input type="text" style="width:100%" aria-label="' . esc_attr( $k ) . '" name="' . esc_attr( 'ck[cookies][' . $i . '][' . $k . ']' ) . '" value="' . esc_attr( $row[ $k ] ?? '' ) . '"></td>';
					}
					echo '</tr>';
				}
				?>
				</tbody>
			</table>
			<p><button type="submit" class="button" name="ck_do" value="suggest_cookies">Fill in from trackers found</button></p>

			<h3>Languages</h3>
			<table class="form-table" role="presentation">
				<?php
				foreach ( $texts as $lang => $t ) {
					consent_kit_field( 'Label for screen readers' . ( $multi ? ' (' . $lang . ')' : '' ), 'ck[texts][' . $lang . '][label]', $t['label'] ?? '' );
					if ( $multi ) {
						echo '<tr><th scope="row">Remove ' . esc_html( $lang ) . '</th><td><label><input type="checkbox" name="' . esc_attr( 'ck[texts][' . $lang . '][remove]' ) . '" value="1"> Remove this language</label></td></tr>';
					}
				}
				consent_kit_field( 'Add a language', 'ck[newLang]', '', 'Two-letter code, for example es. Its fields appear after you save. With Polylang, the banner follows the page language.', 'maxlength="2" style="width:4em"' );
				?>
				<tr><th scope="row"><label for="ck-default-lang">Default language</label></th><td><select id="ck-default-lang" name="ck[defaultLang]">
					<?php foreach ( array_keys( $texts ) as $lang ) : ?>
						<option value="<?php echo esc_attr( $lang ); ?>" <?php selected( $cfg['defaultLang'] ?? '', $lang ); ?>><?php echo esc_html( $lang ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			</table>

			<h3>Policy pages</h3>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="ck-policy-url">Policy as a full URL</label></th><td><input type="url" class="regular-text" id="ck-policy-url" name="ck[policyUrl]" value="<?php echo esc_attr( is_string( $policy ) && preg_match( '#^https?://#', $policy ) ? $policy : '' ); ?>"><p class="description">Only if the policy is not a page on this site. It should be: policies hosted by a banner service go away with that service.</p></td></tr>
				<tr><th scope="row">Keep out of search results</th><td>
					<?php
					$legal = (array) ( $cfg['wp']['legalPages'] ?? array() );
					foreach ( $pages as $pg ) {
						echo '<label style="display:inline-block;min-width:16em"><input type="checkbox" name="ck[legal][]" value="' . (int) $pg->ID . '" ' . checked( in_array( get_page_uri( $pg ), $legal, true ), true, false ) . '> ' . esc_html( $pg->post_title ) . '</label> ';
					}
					?>
					<p class="description">Ticked pages get noindex, follow and are left out of the Yoast sitemap. Usually the legal notice, privacy and cookie policies.</p>
				</td></tr>
			</table>

			<h3>More colours</h3>
			<table class="form-table" role="presentation">
				<?php
				foreach ( $theme_fields as $k => $label ) {
					if ( ! in_array( $k, $main_colours, true ) ) {
						consent_kit_field( $label, 'ck[theme][' . $k . ']', $cfg['theme'][ $k ] ?? '', '', 'placeholder="' . esc_attr( 'Default: ' . $colour_defaults[ $k ] ) . '"' );
					}
				}
				?>
			</table>

			<h3>Behaviour</h3>
			<table class="form-table" role="presentation">
				<?php
				if ( $current ) {
					echo '<tr><th scope="row">Cookie name</th><td><code>' . esc_html( $cfg['cookie'] ) . '</code><p class="description">Fixed after the first save: changing it would lose every visitor\'s choice. Use "Ask everyone again" instead.</p></td></tr>';
				} else {
					consent_kit_field( 'Cookie name', 'ck[cookie]', $cfg['cookie'], 'Stores each visitor\'s choice. Lowercase letters, numbers and underscores. It cannot be changed later.' );
				}
				consent_kit_field( 'Site', 'ck[site]', (string) ( $cfg['site'] ?? '' ), 'Host name of the site visitors see. Sent with each choice to the log and shown as the provider of the banner cookie in [consent_kit_cookies]. Change it only when this WordPress feeds a site on another host, such as a headless front end. Leave it empty for this site\'s own host.' );
				consent_kit_field( 'Remember the choice for (days)', 'ck[maxAgeDays]', (string) $cfg['maxAgeDays'], '1 to 395. 180 is common.' );
				?>
				<tr><th scope="row">Global Privacy Control</th><td><label><input type="checkbox" name="ck[respectGpc]" value="1" <?php checked( ! empty( $cfg['respectGpc'] ) ); ?>> Treat browsers that send Global Privacy Control as Reject</label></td></tr>
				<tr><th scope="row">Consent log</th><td><label><input type="checkbox" name="ck[log]" value="1" <?php checked( ! empty( $cfg['wp']['log'] ) ); ?>> Keep a log of every choice, as proof (no IP address)</label></td></tr>
				<?php
				consent_kit_field( 'Keep log entries for (days)', 'ck[logRetentionDays]', (string) ( $cfg['wp']['logRetentionDays'] ?? 1095 ), '30 to 3650. Three years (1095) is common.' );
				?>
				<tr><th scope="row"><label for="ck-origins">Other sites that log here</label></th><td><textarea class="regular-text" rows="2" id="ck-origins" name="ck[allowedOrigins]"><?php echo esc_textarea( implode( "\n", (array) ( $cfg['wp']['allowedOrigins'] ?? array() ) ) ); ?></textarea><p class="description">Host names, one per line, for sites without WordPress that send their choices to this site's log.</p></td></tr>
				<tr><th scope="row"><label for="ck-hide">Hide while the banner is open</label></th><td><textarea class="regular-text" rows="2" id="ck-hide" name="ck[hideWhileOpen]"><?php echo esc_textarea( implode( "\n", (array) ( $cfg['hideWhileOpen'] ?? array() ) ) ); ?></textarea><p class="description">CSS selectors, one per line, for example a chat bubble that would cover the banner.</p></td></tr>
				<?php consent_kit_field( 'Stacking order (z-index)', 'ck[zIndex]', (string) $cfg['zIndex'] ); ?>
			</table>
			<p><button type="submit" class="button button-primary" name="ck_do" value="save">Save settings</button></p>
		</details>
	</form>
	<?php
}

/* ---------------------------------------------------------------- menu, links, redirects, notices */

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Consent Kit', 'Consent Kit', 'manage_options', CONSENT_KIT_PAGE, 'consent_kit_options_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( CONSENT_KIT_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( consent_kit_settings_url() ) . '">Settings</a>' );
		return $links;
	}
);

// The consent log used to be under Tools. Old links and bookmarks land on its new tab. This runs on
// init because wp-admin refuses an unknown Tools page before admin_init fires.
add_action(
	'init',
	function () {
		global $pagenow;
		if ( 'tools.php' === $pagenow && isset( $_GET['page'] ) && 'consent-kit-log' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a redirect to another admin page; it changes nothing.
			$args = array( 'tab' => 'log' );
			if ( isset( $_GET['consent_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- carried over to the read-only lookup.
				$args['consent_id'] = preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_GET['consent_id'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- carried over to the read-only lookup.
			}
			wp_safe_redirect( consent_kit_settings_url( $args ) );
			exit;
		}
	}
);

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) || consent_kit_old_plugin() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_' . CONSENT_KIT_PAGE === $screen->id ) {
			return;
		}
		if ( ! consent_kit_config() ) {
			echo '<div class="notice notice-warning"><p><strong>Consent Kit</strong> is installed but has no settings for this site yet, so no banner is shown. <a href="' . esc_url( consent_kit_settings_url() ) . '">Set it up</a>.</p></div>';
			return;
		}
		$others = consent_kit_active_banner_plugins();
		if ( $others ) {
			echo '<div class="notice notice-warning"><p><strong>Consent Kit</strong> is live and ' . esc_html( implode( ', ', $others ) ) . ' is still active, so visitors may see two cookie banners. Deactivate it once Consent Kit looks right.</p></div>';
		}
	}
);
