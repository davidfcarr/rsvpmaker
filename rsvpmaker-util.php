<?php 
/*

utilities

*/

if ( ! function_exists( 'rsvpmaker_debug_toggle_from_get' ) ) {
	function rsvpmaker_debug_toggle_from_get() {
		if ( ! isset( $_GET['debug'] ) ) {
			return;
		}

		$key   = 'rsvpmaker_debug_logging';
		$debug = sanitize_text_field( wp_unslash( $_GET['debug'] ) );

		if ( '0' === $debug ) {
			delete_transient( $key );
			return;
		}

		$hours = is_numeric( $debug ) ? intval( $debug ) : 1;
		if ( $hours < 1 ) {
			$hours = 1;
		}

		set_transient( $key, 1, $hours * HOUR_IN_SECONDS );
	}
}

if ( ! function_exists( 'rsvpmaker_debug_enabled' ) ) {
	function rsvpmaker_debug_enabled() {
		rsvpmaker_debug_toggle_from_get();

		return (bool) get_transient( 'rsvpmaker_debug_logging' );
	}
}

if ( ! function_exists( 'rsvpmaker_log' ) ) {
	function rsvpmaker_log( $msg, $context = '' ) {
		if ( ! rsvpmaker_debug_enabled() ) {
			return;
		}

		if ( ! is_string( $msg ) ) {
			$msg = var_export( $msg, true );
		}

		if ( ! is_string( $context ) ) {
			$context = var_export( $context, true );
		}

		$entry = trim( 'RSVPMaker ' . $context . ' ' . $msg );
		error_log( $entry );
	}
}

if ( ! function_exists( 'rsvpmaker_debug_log' ) ) {
	function rsvpmaker_debug_log( $msg, $context = '' ) {
		rsvpmaker_log( $msg, $context );
	}
}

function get_rsvpmaker_event_table() {

	global $wpdb;

	return $wpdb->prefix . 'rsvpmaker_event';

}
function rsvpmaker_future_event_titles( $refresh = false ) {

	global $wpdb;

	$rsvpmaker_future_event_titles = get_transient('rsvpmaker_future_event_titles');	

	if(empty($rsvpmaker_future_event_titles) || $refresh) {

		$rsvpmaker_future_event_titles = array();

		$event_table = get_rsvpmaker_event_table();

		$sql = $wpdb->prepare("SELECT event_table.*, posts.post_title FROM %i event_table JOIN %i posts ON posts.ID = event_table.event WHERE enddate > NOW() ORDER BY date",$event_table, $wpdb->posts	);

		$results = $wpdb->get_results($sql);

		foreach($results as $row)

		{

			$event = (int) $row->event;

			$rsvpmaker_future_event_titles[$event] = $row;

		}

		set_transient('rsvpmaker_future_event_titles',$rsvpmaker_future_event_titles, HOUR_IN_SECONDS);	

	}

	return $rsvpmaker_future_event_titles;

}
if(!function_exists('get_rsvpmaker_timestamp')) {

	function get_rsvpmaker_timestamp( $post_id ) {

		$event = get_rsvpmaker_event($post_id);

		return intval($event->ts_start);

	}

}
function add_rsvpmaker_event($post_id,$date,$enddate='',$display_type='',$tz='') {

	global $rsvp_options, $wpdb;

	$ts_start = rsvpmaker_strtotime($date);

	if($enddate)

	{

		$ts_end = rsvpmaker_strtotime($enddate);

	}

	else {

		$ts_end = $ts_start + HOUR_IN_SECONDS;

		$enddate = rsvpmaker_date('Y-m-d H:i:s',$ts_end);

	}

	if(!$tz)

		$tz = get_option('timezone_string');

	$values = array('event' => $post_id, 'post_title' => get_the_title($post_id), 'ts_start' => $ts_start,'ts_end' => $ts_end, 'date' => $date, 'enddate' => $enddate, 'display_type' => '', 'timezone' => $tz);
	if($wpdb->get_var($wpdb->prepare("SELECT event from %i where event=%d".$wpdb->prefix."rsvpmaker_event",$post_id)) )

		$wpdb->update($wpdb->prefix."rsvpmaker_event",$values,array('event' => $post_id));

	else

		$wpdb->insert($wpdb->prefix."rsvpmaker_event",$values);

	// Invalidate cache for this event
	wp_cache_delete('rsvpmaker_event_' . intval($post_id));
}
add_action('save_post','add_rsvpmaker_new_event_defaults',12,3);

//from wp_insert_post action

function add_rsvpmaker_new_event_defaults($post_id,$post,$is_update) {

	global $rsvp_options,$wpdb;

	if(($post->post_status != 'auto-draft') || $is_update || ($post->post_type != 'rsvpmaker' && $post->post_type != 'rsvpmaker_template') )

		return;

	if($post->post_type == 'rsvpmaker_template')

	{

		rsvpmaker_defaults_for_post($post_id);

		return;

	}

	if(isset($_GET['t']))

	{

	$t = intval($_GET['t']);

	add_post_meta($post_id,'_meet_recur',$t);

	rsvpmaker_copy_metadata($t, $post_id);

	//alter this for template

	$mins = ($rsvp_options['defaultmin'] > 10) ? $rsvp_options['defaultmin'] : '00';

	$tstring = $rsvp_options['defaulthour'].':'.$mins.':00';

	$time = rsvpmaker_strtotime($tstring);

	$endtime = $time + HOUR_IN_SECONDS;

	$tz = get_option('timezone_string');

	$nv = array('event'=>$post_id, 'ts_start'=>$time, 'ts_end'=>$endtime, 'date'=>rsvpmaker_date('Y-m-d H:i:s',$time), 'enddate'=>rsvpmaker_date('Y-m-d H:i:s',$endtime), 'display_type'=>'', 'timezone'=>$tz);

	$wpdb->insert($wpdb->prefix."rsvpmaker_event",$nv);

}

else

{

	$mins = ($rsvp_options['defaultmin'] > 10) ? $rsvp_options['defaultmin'] : '00';

	$tstring = $rsvp_options['defaulthour'].':'.$mins.':00';

	$time = rsvpmaker_strtotime($tstring);

	$endtime = $time + HOUR_IN_SECONDS;

	$tz = get_option('timezone_string');

	$nv = array('event'=>$post_id, 'ts_start'=>$time, 'ts_end'=>$endtime, 'date'=>rsvpmaker_date('Y-m-d H:i:s',$time), 'enddate'=>rsvpmaker_date('Y-m-d H:i:s',$endtime), 'display_type'=>'', 'timezone'=>$tz);

	$wpdb->insert($wpdb->prefix."rsvpmaker_event",$nv);

	rsvpmaker_defaults_for_post($post_id);	

}

}
function rsvp_default_content_from_template($content) {

	global $wpdb, $post;

	if(isset($_GET['post_type']) && $_GET['post_type'] == 'rsvpmaker_form') {
		return '<!-- wp:rsvpmaker/formfield {"label":"First Name","slug":"first","guestform":true,"sluglocked":true,"required":"required"} /-->
			<!-- wp:rsvpmaker/formfield {"label":"Last Name","slug":"last","guestform":true,"sluglocked":true,"required":"required"} /-->
			<!-- wp:rsvpmaker/formfield {"label":"Email","slug":"email","sluglocked":true,"required":"required"} /-->';
	}

	if(isset($_GET['t'])) {

		$t = intval($_GET['t']);

		$tpl = get_post($t);

		$content = $tpl->post_content;

	}

	return $content;

}
add_action('admin_init','copy_to_rsvp_template');
function copy_to_rsvp_template() {

	global $wpdb,$current_user;

	if(isset($_GET['copy_to_rsvp_template'])) {

		$from = intval($_GET['copy_to_rsvp_template']);

		if(!current_user_can('edit_post',$from)) {

			wp_die('Insufficient permissions');

			return;//only allow if user has editing rights to post

		}

		$source = get_post($from);

		$new['post_content'] = $source->post_content;

		$new['post_type'] = 'rsvpmaker_template';

		$new['post_title'] = '';

		$new['post_status'] = 'draft';

		$new['post_author'] = $current_user->ID;

		$post_id = wp_insert_post($new);
		$from = intval($_GET['copy_to_rsvp_template']);

		$sql = $wpdb->prepare("select * from %i WHERE post_id=%d",$wpdb->postmeta,$from);

		$results = $wpdb->get_results( $sql );

		$docopy = array( '_add_timezone', '_convert_timezone', '_calendar_icons', 'tm_sidebar', 'sidebar_officers' );

		if ( is_array( $results ) ) {

			foreach ( $results as $row ) {

				if ( ( strpos( $row->meta_key, 'rsvp' ) && ( $row->meta_key != '_rsvp_dates' ) ) || ( in_array( $row->meta_key, $docopy ) ) ) {

					update_post_meta( $post_id, $row->meta_key, $row->meta_value );

				}

			}

		}

		$loc = admin_url("post.php?action=edit&post=".$post_id);

		wp_safe_redirect($loc);

		exit;		

	}

}
function rsvp_default_title_from_template($content) {

	if(isset($_GET['t'])) {

		$t = intval($_GET['t']);

		$tpl = get_post($t);

		$content = $tpl->post_title;

	}

	return $content;

} 
add_filter('default_title','rsvp_default_title_from_template');

add_filter('default_content','rsvp_default_content_from_template');
function rsvpmaker_add_event_row ($post_id, $date, $end, $type, $timezone = '', $post_title = '') {

	global $wpdb, $post;

	$event_table = $wpdb->prefix . 'rsvpmaker_event';

	if(empty($timezone))

		$timezone = wp_timezone_string();

	rsvpmaker_set_timezone( $timezone );

	$ts_start = strtotime($date);

	if(strpos($end,'-'))

		$enddate = $end;

	else

		$enddate = rsvpmaker_make_end_date ($date,$type,$end);

	//printf('<p class="add_event_row">%s to %s</p>',$end,$enddate);

	$ts_end = strtotime($enddate);

	if(empty($post_title))

		$post_title = get_the_title($post_id);

	$nv = array('display_type'=>$type, 'date'=>$date, 'enddate'=>$enddate, 'ts_start'=>$ts_start, 'ts_end'=>$ts_end, 'timezone'=>$timezone, 'event'=>$post_id,'post_title'=>$post_title);	

	$wpdb->insert($event_table,$nv);
	// error_log('rsvpmaker_add_event_row '. var_export($nv,true));

	return (object) array('event' => $post_id, 'display_type' => $type, 'date' => $date,'enddate' => $enddate, 'ts_start' => $ts_start, 'ts_end' => $ts_end, 'timezone' => $timezone,'justupdated' => true);

}

function rsvpmaker_update_event_fields ($event_post_id, $nv) {

	global $wpdb, $post, $rsvp_options;

	$event_table = $wpdb->prefix . 'rsvpmaker_event';

	if ( empty( $nv ) || ! is_array( $nv ) ) {
		return;
	}

	$set_parts = array();
	$values = array();

	foreach ( $nv as $field => $value ) {
		$set_parts[] = $wpdb->prepare( "%i = %s", $field, $value );
	}

	if ( ! empty( $set_parts ) ) {
		$sql = "UPDATE " . $wpdb->prepare( "%i", $event_table ) . " SET " . implode( ", ", $set_parts ) . " WHERE event = " . $wpdb->prepare( "%d", $event_post_id );
		// error_log('rsvpmaker_update_event_fields '.$sql);
		$result = $wpdb->query( $sql );
		// error_log('rsvpmaker_update_event_fields result '.var_export($result,true));
		
		// Invalidate cache for this event
		wp_cache_delete('rsvpmaker_event_' . intval($event_post_id));
	}
}

function rsvpmaker_update_event_field ($event_post_id, $field, $value) {

	global $wpdb, $post, $rsvp_options;

	$event_table = $wpdb->prefix . 'rsvpmaker_event';

	if('date' == $field) {

		$date = $value;

		$ts_start = rsvpmaker_strtotime($date);

		$sql = $wpdb->prepare("UPDATE %i SET date=%s, ts_start=%d WHERE event=%d ",$event_table,$date,$ts_start,$event_post_id);
		// error_log('rsvpmaker_update_event_field date '.$sql);
		delete_transient('rsvpmakers');

	}

	elseif('enddate' == $field) {

		$date = $wpdb->get_var($wpdb->prepare("SELECT date from %i WHERE event=%d",$event_table,$event_post_id));

		$enddate = $value;

		$ts_start = rsvpmaker_strtotime($date);

		$ts_end = rsvpmaker_strtotime($enddate);

		$sql = $wpdb->prepare("UPDATE %i SET enddate=%s, ts_end=%d WHERE event=%d ",$event_table,$enddate,$ts_end,$event_post_id);
		// error_log('rsvpmaker_update_event_field date '.$sql);

	}

	else {

		$sql = $wpdb->prepare("UPDATE %i SET %i=%s WHERE event=%d ",$event_table,$field,$value,$event_post_id);
		// error_log('rsvpmaker_update_event_field date '.$sql);

	}

	$result = $wpdb->query($sql);
	// error_log('rsvpmaker_update_event_field result '.var_export($result,true));
	
	// Invalidate cache for this event
	wp_cache_delete('rsvpmaker_event_' . intval($event_post_id));

}

function get_rsvpmaker_event( $post_id ) {
	if('rsvpmaker' != get_post_type($post_id))
		return;
	$rsvpmaker_event = get_rsvpmaker_global($post_id);
	if(isset($rsvpmaker_event->event))
	{
		return $rsvpmaker_event;
	}

	if ( empty( $post_id ) ) {

		return;

	}

	// Check cache first
	$cache_key = 'rsvpmaker_event_' . intval($post_id);
	$row = wp_cache_get($cache_key);
	
	if (false !== $row) {
		return $row;
	}

	global $wpdb;
	$wpdb->show_errors();

	$sql = $wpdb->prepare("SELECT *, date as datetime, date_format(date,'%%M %%e, %%Y') as dateformatted FROM %i WHERE event=%d",$wpdb->prefix . 'rsvpmaker_event',$post_id);

	$row = $wpdb->get_row( $sql );

	if(!$row)

		return;

	$row->ts_start = intval($row->ts_start);

	$row->ts_end = intval($row->ts_end);

	//sanity check

	if($row->ts_start > $row->ts_end) {

		$row->ts_end = intval($row->ts_start) + HOUR_IN_SECONDS;

		if(empty($row->timezone))

			$row->timezone = wp_timezone_string();

		$row->enddate = rsvpmaker_date('Y-m-d H:i:s',$row->ts_end,$row->timezone );

		$sql = $wpdb->prepare("UPDATE %i SET ts_end=%d, enddate=%s, timezone=%s WHERE event=%d",$wpdb->prefix . "rsvpmaker_event",$row->ts_end,$row->enddate,$row->timezone,$post_id);
		// error_log('rsvpmaker_event sanity check '.$sql);

		$wpdb->query($sql);

	}

	if(is_single())

	{

		if(empty($row->ts_start) && !empty($row->date))

		{

			$row->ts_start = rsvpmaker_strtotime($row->date);

			$sql = $wpdb->prepare("UPDATE %i SET ts_start=%s WHERE event=%d",$wpdb->prefix."rsvpmaker_event",$row->ts_start,$post_id);

			$wpdb->query($sql);
			delete_transient('rsvpmakers');

		}

	if(empty($row->ts_end) && !empty($row->enddate))

		{

			$row->ts_end = rsvpmaker_strtotime($row->enddate);
			$wpdb->query($wpdb->prepare("UPDATE %i SET ts_end=%d WHERE event=%d",$wpdb->prefix . "rsvpmaker_event",$row->ts_end,$post_id));

		}

	}

	// Cache the event data for 1 hour
	wp_cache_set($cache_key, $row, '', HOUR_IN_SECONDS);

	return $row;

}
add_shortcode('rsvpmaker_future_event_titles','rsvpmaker_future_event_titles_test');
function rsvpmaker_future_event_titles_test () {

	$events = rsvpmaker_future_event_titles(true);

	$output = '';

	foreach($events as $event) {

		$output .= sprintf('<p>%s %s</p>',  esc_html($event->post_title),  esc_html($event->date));

	}

	return $output;

}
function get_rsvp_event_time( $post_id ) {

	$times = get_rsvp_event_times(  );

	if(isset($times[$post_id]))

		return $times[$post_id];

	$times = get_past_rsvp_event_times();

	if(isset($times[$post_id]))

		return $times[$post_id];

	$times = get_rsvp_event_times(true);

	if(isset($times[$post_id]))

		return $times[$post_id];

}
function get_rsvp_event_times( $refresh = false ) {

	global $rsvp_event_timestamps, $wpdb;

	if(empty($rsvp_event_timestamps) && !$refresh) {

		$rsvp_event_timestamps = get_transient('rsvp_event_timestamps');	

	}	

	if(empty($rsvp_event_timestamps) || $refresh) {

		$event_table = get_rsvpmaker_event_table();

		$sql = $wpdb->prepare("SELECT event, ts_start FROM %i WHERE date > NOW() ORDER BY date",$event_table);

		$results = $wpdb->get_results($sql);

		foreach($results as $row)

			$rsvp_event_timestamps[$row->event] = (int) $row->ts_start;

		set_transient('rsvp_event_timestamps',$rsvp_event_timestamps, HOUR_IN_SECONDS);	

	}	

	return $rsvp_event_timestamps;

}
function get_past_rsvp_event_times( ) {

	global $wpdb;

	$rsvp_past_event_timestamps = get_transient('rsvp_past_event_timestamps');	

	if(empty($rsvp_event_timestamps)) {

		$event_table = get_rsvpmaker_event_table();

		$sql = $wpdb->prepare("SELECT * FROM %i WHERE date <= NOW() ORDER BY date",$event_table);

		$results = $wpdb->get_results($sql);

		foreach($results as $row)

			$rsvp_past_event_timestamps[$row->event] = $row->ts_start;

		set_transient('rsvp_past_event_timestamps',$rsvp_past_event_timestamps, HOUR_IN_SECONDS);	

	}	

	return $rsvp_past_event_timestamps;

}
function rsvpmaker_create_nonce() {

	global $rsvpmaker_nonce;

	$rsvpmaker_nonce = array('field' => 'timelord','key' => 'galifrey','value' => wp_create_nonce('galifrey'));

}
function rsvpmaker_nonce($mode = 'echo'){

	global $rsvpmaker_nonce;

	if($mode == 'value')

		return $rsvpmaker_nonce['value'];

	if($mode == 'query')

		return $rsvpmaker_nonce['field'].'='.$rsvpmaker_nonce['value'];

	$output = sprintf('<input type="hidden" name="%s" class="%s" value="%s" />',esc_attr($rsvpmaker_nonce['field']),esc_attr($rsvpmaker_nonce['field']),esc_attr($rsvpmaker_nonce['value']));

	if($mode == 'echo')

		echo wp_kses_post( $output );

	else

		return $output;

}
function rsvpmaker_verify_nonce() {

	return wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION );

}
function rsvpmaker_nonce_data($mode = 'key'){

	global $rsvpmaker_nonce;

	if(($mode == 'key') && isset($rsvpmaker_nonce['key']))

		return $rsvpmaker_nonce['key'];

	if(empty($_REQUEST[ RSVPMAKER_NONCE_FIELD ]))

		return false;

	return sanitize_text_field($_REQUEST[ RSVPMAKER_NONCE_FIELD ]);

}
function rsvpmaker_get_timezone_string( $post_id = 0 ) {

	global $post;

	if ( ! $post_id && ! empty( $post->ID ) ) {

		$post_id = $post->ID;

	}

	$timezone = wp_timezone_string();

	if ( $post_id ) {
		$event = get_rsvpmaker_event($post_id);
		if ( ! empty( $event ) && !empty( $event->timezone ) ) {
			$timezone = $event->timezone;
		}
	}

	if(!empty($timezone) && (strpos($timezone,'/') || strpos($timezone,'TC')))

		return $timezone;

	else

		return 'UTC';

}
add_action('rsvpmaker_add_timestamps','rsvpmaker_add_timestamps');

function rsvpmaker_add_timestamps() {

	global $default_tz,$wpdb;

	$last_tz = '';

	$sql     = $wpdb->prepare("SELECT * FROM %i WHERE ts_start=0 LIMIT 0,100",$wpdb->prefix . 'rsvpmaker_event');

	$list    = $wpdb->get_results( $sql );

	if ( $list ) {

		foreach ( $list as $event ) {

			$timezone = rsvpmaker_get_timezone_string( $event->event );

			if ( $timezone != $last_tz ) {

				rsvpmaker_set_timezone( $timezone );

				$last_tz = $timezone;

			}

			$t   = strtotime( $event->date );

			$end = strtotime( $event->enddate );

			$sql = $wpdb->prepare( 'UPDATE %i SET ts_start=%d, ts_end=%d, timezone=%s WHERE event=%d',$wpdb->prefix . 'rsvpmaker_event', $t, $end, $timezone, $event->event);

			$wpdb->query( $sql );
			delete_transient('rsvpmakers');

		}

	}

	if ( $last_tz != $default_tz ) {

		rsvpmaker_set_timezone( $default_tz );

	}

}
function rsvpmaker_fix_timezone( $timezone = '' ) {
	global $post;
	if ( empty( $timezone ) ) {
		$timezone = get_option( 'timezone_string' );
	}
	if ( isset( $post->ID ) ) {
		$post_tz = get_post_meta( $post->ID, '_rsvp_timezone_string', true );
		if ( ! empty( $post_tz ) && $post_tz != $timezone ) {
			$timezone = $post_tz;
		}
	}
	if ( ! empty( $timezone ) ) {
		rsvpmaker_set_timezone( $timezone );
	}

}
function rsvpmaker_restore_timezone() {
	global $default_tz;
	rsvpmaker_set_timezone( $default_tz );
}

// Validate and set timezone safely after normalizing variants such as UTC+3.
function rsvpmaker_set_timezone( $timezone = '' ) {
	$timezone = rsvpmaker_normalize_timezone( $timezone );
	if ( empty( $timezone ) ) {
		return false;
	}

	try {
		new DateTimeZone( $timezone );
		date_default_timezone_set( $timezone );
		return true;
	} catch ( Exception $e ) {
		return false;
	}
}
function rsvpmaker_strtotime( $string, $timezone = '', $baseTimestamp = null ) {
    if ( empty( $string ) ) {
        return 0;
    }

    $string = str_replace( '::', ':', $string );

    // Normalize the timezone string (e.g. convert 'UTC+8' -> '+08:00')
    $timezone = rsvpmaker_normalize_timezone( $timezone );

    try {
        $tz_object = new DateTimeZone( $timezone );
        
        // Handle base timestamp
        $base = $baseTimestamp ? "@$baseTimestamp" : 'now';
        $dt = new DateTime( $base );
        $dt->setTimezone( $tz_object );
        
        // Apply relative or absolute time string
        $dt->modify( $string );
        
        return $dt->getTimestamp();
    } catch ( Exception $e ) {
        // Fallback to basic strtotime if timezone parsing fails
        return strtotime( $string, $baseTimestamp ?? time() );
    }
}

/**
 * Normalizes timezone formats so PHP DateTimeZone accepts them.
 * Converts 'UTC+8' -> '+08:00', 'UTC-5' -> '-05:00', etc.
 */
function rsvpmaker_normalize_timezone( $timezone = '' ) {
    global $post;

    if ( empty( $timezone ) ) {
        $timezone = get_option( 'timezone_string' );
    }

    if ( isset( $post->ID ) ) {
        $post_tz = get_post_meta( $post->ID, '_rsvp_timezone_string', true );
        if ( ! empty( $post_tz ) ) {
            $timezone = $post_tz;
        }
    }

    if ( empty( $timezone ) ) {
        // WordPress fallback if timezone_string option is empty
		$gmt_offset = (float) get_option( 'gmt_offset', 0 );
		$offset_abs = abs( $gmt_offset );
		$hours = (int) floor( $offset_abs );
		$minutes = (int) round( ( $offset_abs - $hours ) * 60 );
		if ( 60 === $minutes ) {
			$hours += 1;
			$minutes = 0;
		}
		$timezone = sprintf( '%s%02d:%02d', ( $gmt_offset < 0 ? '-' : '+' ), $hours, $minutes );
    }

	$timezone = trim( (string) $timezone );

	if ( preg_match( '/^(UTC|GMT)$/i', $timezone ) ) {
		return 'UTC';
	}

	// Convert 'UTC+8', 'UTC-05:00', 'GMT+2', etc. to valid offsets ('+08:00').
	if ( preg_match( '/^(UTC|GMT)\s*([+-])\s*(\d{1,2})(?::?(\d{2}))?$/i', $timezone, $matches ) ) {
		$sign = $matches[2];
		$hours = str_pad( $matches[3], 2, '0', STR_PAD_LEFT );
		$minutes = isset( $matches[4] ) && $matches[4] !== '' ? str_pad( $matches[4], 2, '0', STR_PAD_LEFT ) : '00';
		return "{$sign}{$hours}:{$minutes}";
	}

	if ( preg_match( '/^([+-])(\d{1,2})(?::?(\d{2}))?$/', $timezone, $matches ) ) {
		$sign = $matches[1];
		$hours = str_pad( $matches[2], 2, '0', STR_PAD_LEFT );
		$minutes = isset( $matches[3] ) && $matches[3] !== '' ? str_pad( $matches[3], 2, '0', STR_PAD_LEFT ) : '00';
		return "{$sign}{$hours}:{$minutes}";
    }

    return $timezone;
}

function rsvpmaker_mktime( $hour = null, $minute = null, $second = null, $month = null, $day = null, $year = null, $timezone = '' ) {

	rsvpmaker_fix_timezone($timezone);

	$t = mktime( (int) $hour, (int) $minute, (int) $second, (int) $month, (int) $day, (int) $year );

	rsvpmaker_restore_timezone();

	return $t;

}


function rsvpmaker_short_date( $post_id, $and_time = false, $end_time = false ) {

	global $rsvp_options, $wpdb;

	if ( ! strpos( $rsvp_options['time_format'], 'T' ) && get_post_meta( $post_id, '_add_timezone', true ) ) {

		$rsvp_options['time_format'] .= ' T';

	}

	$event_table = $wpdb->prefix . 'rsvpmaker_event';

	$sql         = $wpdb->prepare("SELECT * FROM %i where event=%d",$event_table,$post_id);

	$timerow     = $wpdb->get_row( $sql );

	if ( ! $timerow->display_type || ( $timerow->display_type == 'allday' ) ) {

		$end_time = false;

	}

	if ( $timerow->display_type == 'allday' ) {

		$and_time = false;

	}

	if ( empty( $timerow ) ) {

		return;

	}

	rsvpmaker_fix_timezone();

	$output = $start_date = wp_date( $rsvp_options['short_date'], $timerow->ts_start );

	if ( $and_time ) {

		$time_format = $rsvp_options['time_format'];

		$time        = wp_date( $time_format, $timerow->ts_start );

		$output     .= ' '. esc_html__('at','rsvpmaker').' ' . $time;

	}

	if ( $end_time ) {

		$end_date = wp_date( $rsvp_options['short_date'], $timerow->ts_end );

		if ( ( $end_date != $start_date ) || $and_time ) {

			$output .= ' ' .  esc_html__( 'to', 'rsvpmaker' ) . ' ';

		}

		if ( $end_date != $start_date ) {

			$output .= $end_date . ' ';

		}

		if ( $and_time ) {

			$time    = wp_date( $time_format, $timerow->ts_end );

			$output     .= ' '. esc_html__('at','rsvpmaker').' ' . $time;

		}

	}

	rsvpmaker_restore_timezone();

	return $output;

}


function rsvpmaker_timestamp_to_time( $t, $add_tz = false, $tz_string = '' ) {

	global $rsvp_options, $wpdb, $post;

	if ( ! strpos( $rsvp_options['time_format'], 'T' ) && ( $add_tz || get_post_meta( $post->ID, '_add_timezone', true ) ) ) {

		$rsvp_options['time_format'] .= ' T';

	}

	return rsvpmaker_date( $rsvp_options['time_format'], $t, $tz_string );

}
function rsvpmaker_date( $date_format = '', $t = 0, $tzstring = '') {
    global $post;

    $t = intval($t);

    if ( strpos( $date_format, '%' ) !== false ) {
        $date_format = rsvpmaker_strftime_format_to_date_format( $date_format );
    }
    
    $post_id = ( empty( $post->ID ) ) ? 0 : $post->ID;

    if ( empty( $tzstring ) ) {
        $tzstring = rsvpmaker_get_timezone_string( $post_id );
    }

    if ( empty( $date_format ) ) {
        $date_format = 'F jS, Y g:i A T';
    }

    if ( empty( $t ) ) {
        $t = time();
    }

    if ( ! is_int( $t ) ) {
        $t = rsvpmaker_strtotime( $t );
    }

    $is_custom_offset = false;
    $clean_tzstring   = trim( $tzstring );

    // --- HANDLE UTC-7 STYLE OFFSETS ---
    if ( preg_match( '/^UTC([+-])(\d+)(?::(\d+))?$/i', $clean_tzstring, $matches ) ) {
        $sign    = $matches[1];
        $hours   = intval( $matches[2] );
        $minutes = isset( $matches[3] ) ? intval( $matches[3] ) : 0;

        $offset_seconds = ( ( $hours * 3600 ) + ( $minutes * 60 ) );
        
        if ( $sign === '+' ) {
            $t += $offset_seconds;
        } else {
            $t -= $offset_seconds;
        }

        $tz               = new DateTimeZone( 'UTC' );
        $is_custom_offset = true; // Mark this as a manually adjusted offset
    } else {
        try {
            $tz = new DateTimeZone( $clean_tzstring );
        } catch ( Exception $e ) {
            $wp_timezone = wp_timezone_string();
            try {
                $tz = new DateTimeZone( $wp_timezone );
            } catch ( Exception $ex ) {
                $tz = new DateTimeZone( 'UTC' );
            }
        }
    }
    // ----------------------------------
    
    // If it's a custom offset, mask out the timezone identifiers first so they don't print "UTC"
    if ( $is_custom_offset ) {
        // We replace unescaped timezone characters (T, e, O, P, p, Z) with a unique placeholder string
        // This avoids wp_date rendering "UTC", "+00:00", etc.
        $placeholder  = '___RSVPMAKER_TZ___';
        $masked_format = preg_replace( '/(?<!\\\\)[TeOPpZ]/', '\\' . implode( '\\', str_split( $placeholder ) ), $date_format );
        
        $output = wp_date( $masked_format, $t, $tz );
        
        // Swap the placeholder back out with the user's exact requested string (e.g., "UTC-7")
        $output = str_replace( $placeholder, $clean_tzstring, $output );
    } else {
        $output = wp_date( $date_format, $t, $tz );
    }

    return $output;
}
function rsvpmaker_date_test() {

	return rsvpmaker_date();

}
add_shortcode( 'rsvpmaker_date_test', 'rsvpmaker_date_test' );
function rsvpmaker_get_sql_now() {
	$date = rsvpmaker_date( 'Y-m-d H:i:s' );
	return $date;
}
function rsvpmaker_get_sql_curdate() {
	$date = rsvpmaker_date( 'Y-m-d 00:00:00' );
	return $date;
}

function get_rsvp_date( $post_id, $format = '' ) {
	if('rsvpmaker' != get_post_type($post_id))
		return;
	global $wpdb, $rsvp_options, $post;
	$rsvpmaker_event = get_rsvpmaker_global($post_id);
	if($rsvpmaker_event && isset($rsvpmaker_event->ts_start)) {
		if (empty($format)) 
		{
			return $rsvpmaker_event->date;
		}
		else {
			$formatted = rsvpmaker_date($rsvp_options[$format],$rsvpmaker_event->ts_start,$rsvpmaker_event->timezone);
			return $formatted;
		}
	}
	elseif (get_post_type($post_id) != 'rsvpmaker') {
		return;
	}
	else {
		rsvpmaker_log('get_rsvp_date by $rsvpmaker_event properties: failed to find object properties for post id '.$post_id);
	}

	if ( empty( $post_id ) ) {

		return;

	}

	$wpdb->show_errors();

	$sql  = $wpdb->prepare('SELECT * FROM %i WHERE event=%d', $wpdb->prefix . 'rsvpmaker_event',$post_id);

	$event = $wpdb->get_row( $sql );
	if($event) {
		$date = $event->date;
		rsvpmakers_add($event);
	}
	else
		return;

	if(empty($format))
		return $date;
	else
		return rsvpmaker_date($rsvp_options[$format],$event->ts_start,$event->timezone);
}
function rsvpmaker_duration_select( $slug, $datevar = array(), $start_time = '', $index = 0 ) {
	global $rsvp_options;
	if ( empty( $datevar ) ) {
		$datevar = array( 'duration' => '' );

	}
	if ( ! empty( $datevar['duration'] ) && is_array( $datevar['duration'] ) ) {
		$duration_type = $datevar['duration'][ $index ];
	} elseif ( ! empty( $datevar['duration'] ) ) {
		$duration_type = $datevar['duration'];
	} else {

		$duration_type = '';

	}
	$end_time = '';
	if ( ! empty( $datevar['end_time'] ) ) {
		$end_time = ( is_array( $datevar['end_time'] ) ) ? $datevar['end_time'][ $index ] : $datevar['end_time'];

	} elseif ( ! empty( $datevar['end'] ) ) {
		$end_time = ( is_array( $datevar['end'] ) ) ? $datevar['end'][ $index ] : $datevar['end'];
	}
	echo '<p><label>' .  esc_html__( 'End Time', 'rsvpmaker' ) . '</label> <select id="end_time_type" name="end_time_type" class="end_time_type" >';
?>
<option value=""><?php 

  echo  esc_html__( 'Not set (optional)', 'rsvpmaker' );  

?>

</option>
<option value="set" 

	<?php 
	if ( $duration_type == 'set' ) {

		echo ' selected="selected" ';}
?>
 ><?php 

  echo  esc_html__( 'Set end time', 'rsvpmaker' );  

?>

</option>
<option value="allday" 

	<?php 
	if ( $duration_type == 'allday' ) {

		echo ' selected="selected" ';}
?>
><?php 

  echo  esc_html__( 'All day/time not shown', 'rsvpmaker' );  

?>

</option>

<?php 
	echo '</select>';

	echo '</p>';

}
function rsvpmaker_duration_select_2021( $duration_type ) {
	echo '<p><label>' .  esc_html__( 'End Time', 'rsvpmaker' ) . '</label> <select id="end_time_type" name="end_time_type" class="end_time_type" >';
?>
<option value=""><?php 

  echo  esc_html__( 'Not set (optional)', 'rsvpmaker' );  

?>

</option>
<option value="set" 

	<?php 
	if ( $duration_type == 'set' ) {

		echo ' selected="selected" ';}
?>
 ><?php 

  echo  esc_html__( 'Set end time', 'rsvpmaker' );  

?>

</option>
<option value="allday" 

	<?php 
	if ( $duration_type == 'allday' ) {

		echo ' selected="selected" ';}
?>
><?php 

  echo  esc_html__( 'All day/time not shown', 'rsvpmaker' );  

?>

</option>
	<?php 
	for ( $i = 2; $i < 8; $i++ ) {

		$multi = 'multi|' . $i;

		$s     = ( $duration_type == $multi ) ? ' selected="selected" ' : '';

		printf( '<option value="%s" %s>%s</option>', esc_attr($multi), esc_attr( $s ),  esc_html($i . ' ' .  esc_html__( 'days/time not shown', 'rsvpmaker' )) );

	}
	echo '</select>';

	echo '</p>';

}
//override legacy function

function get_rsvp_dates( $post_id, $obj = false ) {

	$event = get_rsvpmaker_event($post_id);

	if(!$event)
		return [];

	return array(array('datetime'=>$event->date,'end_time'=>isset($event->enddate) ? $event->enddate : null,'duration'=>isset($event->display_type) ? $event->display_type : ''));
}

function get_events_rsvp_on( $limit = 0 ) {

	global $wpdb;
	$event_table = get_rsvpmaker_event_table();

	$sql = $wpdb->prepare("SELECT *

	 FROM %i posts

	 JOIN %i events ON posts.ID =events.event

	 JOIN %i meta ON posts.ID = meta.post_id AND meta_key='_rsvp_on' AND meta_value=1 

	 WHERE date > %s AND post_status='publish'

	 ORDER BY date ASC ",$wpdb->posts, $event_table, $wpdb->postmeta,rsvpmaker_get_sql_curdate());
	if ( $limit ) {
		$sql .= ' LIMIT 0,' . intval($limit);
	}

	$wpdb->show_errors();

	return $wpdb->get_results( $sql );

}
function is_rsvpmaker_deadline_future( $post_id ) {
	$post_type = get_post_type( $post_id );

	if ( 'rsvpmaker_template' == $post_type )

		return true;

	if ( 'rsvpmaker' != $post_type )

		return false;

	$deadline = (int) get_post_meta( $post_id, '_rsvp_deadline', true );

	$event = get_rsvpmaker_event( $post_id );

	if(!is_object($event))

		return false;

	$start = (int) $event->ts_start;

	$end = (int) $event->ts_end;

	if ( ! $deadline  ) {

		$deadline = $end;

	}

	elseif($deadline < $start) {

		$diff = $start - $deadline;

		if($diff > YEAR_IN_SECONDS){

			//must to be an error

			$deadline = (int) $event->ts_end;

		} 

	}

	//rsvpmaker_debug_log($deadline .':'. rsvpmaker_date('r',$deadline),'deadline');

	return $deadline > time();

}
function get_next_rsvp_on() {
	$events = get_events_rsvp_on( 20 );

	if ( ! is_array( $events ) || empty( $events ) ) {
		return null;
	}

	foreach ( $events as $event ) {
		if ( ! empty( $event->ID ) && is_rsvpmaker_deadline_future( $event->ID ) ) {
			return $event;
		}
	}

	return null;

}

function rsvpmaker_get_events_by_template( $template_id, $order = 'ASC', $output = OBJECT ) {

	// return rsvpmaker_upcoming_data(array('meta_key' => '_meet_recur', 'meta_value' => $template_id));

	global $wpdb;

	$event_table = get_rsvpmaker_event_table();

	// Sanitize $order to prevent SQL injection - whitelist allowed values
	$order = in_array( strtoupper( $order ), array( 'ASC', 'DESC' ) ) ? strtoupper( $order ) : 'ASC';

	$wpdb->show_errors();
	$sql = "SELECT posts.ID, posts.post_title, posts.post_status, posts.post_author, posts.post_modified, posts.ID as postID, events.*, events.date as datetime, date_format(date,'%%M %%e, %%Y') as dateformatted FROM %i posts JOIN %i meta ON posts.ID=meta.post_id JOIN %i events ON events.event = posts.ID WHERE date > %s AND (post_status='publish' OR post_status='draft') AND meta_key='_meet_recur' AND meta_value=%d ORDER BY date " . $order . ", ID ASC";
	return $wpdb->get_results( $wpdb->prepare($sql, $wpdb->posts, $wpdb->postmeta, $event_table, rsvpmaker_get_sql_curdate(), $template_id), $output );

}

function rsvpmaker_next_by_template( $template_id, $order = 'ASC', $output = OBJECT ) {
	global $wpdb;
	$event_table = get_rsvpmaker_event_table();
	
	// Sanitize $order to prevent SQL injection - whitelist allowed values
	$order = in_array( strtoupper( $order ), array( 'ASC', 'DESC' ) ) ? strtoupper( $order ) : 'ASC';
	
	$wpdb->show_errors();
	$sql = "SELECT DISTINCT posts.ID as postID, posts.*, events.*, date as datetime, date_format(date,'%M %e, %Y') as dateformatted, a2.meta_value as template
	 FROM %i posts
	 JOIN %i events  ON posts.ID=events.event
	 JOIN %i a2 ON posts.ID =a2.post_id AND a2.meta_key='_meet_recur' AND a2.meta_value=%d 
	 WHERE date > %s AND (post_status='publish' OR post_status='draft')
	 ORDER BY date " . $order;
	return $wpdb->get_row( $wpdb->prepare($sql, $wpdb->posts,$event_table,$wpdb->postmeta,$template_id, rsvpmaker_get_sql_curdate()), $output );
}
function rsvpmaker_set_template_defaults( $post_id ) {

	global $rsvp_options;

	update_post_meta( $post_id, '_sked_Varies', 1 );

	update_post_meta( $post_id, '_sked_First', '' );

	update_post_meta( $post_id, '_sked_Second', '' );

	update_post_meta( $post_id, '_sked_Third', '' );

	update_post_meta( $post_id, '_sked_Fourth', '' );

	update_post_meta( $post_id, '_sked_Last', '' );

	update_post_meta( $post_id, '_sked_Every', '' );

	update_post_meta( $post_id, '_sked_Even', '' );

	update_post_meta( $post_id, '_sked_Odd', '' );

	update_post_meta( $post_id, '_sked_Sunday', '' );

	update_post_meta( $post_id, '_sked_Monday', '' );

	update_post_meta( $post_id, '_sked_Tuesday', '' );

	update_post_meta( $post_id, '_sked_Wednesday', '' );

	update_post_meta( $post_id, '_sked_Thursday', '' );

	update_post_meta( $post_id, '_sked_Friday', '' );

	update_post_meta( $post_id, '_sked_Saturday', '' );

	update_post_meta( $post_id, '_sked_hour', str_pad( $rsvp_options['defaulthour'], 2, '0', STR_PAD_LEFT ) );

	update_post_meta( $post_id, '_sked_minutes', str_pad( $rsvp_options['defaultmin'], 2, '0', STR_PAD_LEFT ) );

	update_post_meta( $post_id, '_sked_stop', '' );

	update_post_meta( $post_id, '_sked_duration', '' );

}
function rsvpmaker_get_templates( $criteria = '', $include_drafts = false ) {

	global $wpdb;

	$templates = array();

	$status_sql = $include_drafts ? "(post_status='publish' OR post_status='draft')" : "post_status='publish'";
	$sql        = "SELECT posts.* FROM %i posts WHERE post_type='rsvpmaker_template' AND $status_sql";
	if ( ! empty( $criteria ) ) {
		$sql .= " " . sanitize_text_field( $criteria );
	}
	$sql .= " ORDER BY post_title";
	$sql        = $wpdb->prepare( $sql, $wpdb->posts );
	$results    = $wpdb->get_results( $sql );

	foreach ( $results as $template ) {

		$templates[ $template->ID ] = $template;

		delete_post_meta( $template->ID, '_rsvp_dates' );

		delete_post_meta( $template->ID, '_meet_recur' );

	}

	delete_transient( 'rsvpmakerdates' );// clear date cache

	return $templates;

}
function get_next_rsvpmaker() {

	$events = rsvpmaker_get_future_events( '', 1 );

	return $events[0];

}
function rsvpmaker_get_events_by_author( $author, $limit = '', $status = '' ) {

	global $wpdb;

	$table = get_rsvpmaker_event_table();

	$wpdb->show_errors();

	$status_clause = ( $status === 'publish' ) ? " AND post_status='publish' " : " AND (p.post_status='publish' OR p.post_status='draft') ";
	$sql = "SELECT * FROM %i p JOIN %i e ON p.ID =e.event WHERE p.post_author=%d AND e.date > %s " . $status_clause . ' ORDER BY date ';
	if ( ! empty( $limit ) ) {

		$sql .= ' LIMIT 0,' . intval($limit) . ' ';

	}
	$sql = $wpdb->prepare( $sql, $wpdb->posts, $table, intval( $author ), rsvpmaker_get_sql_now() );
	return $wpdb->get_results( $sql );

}
function rsvpmaker_reminders_nudge() {
	$posts_with_reminders = rsvpmaker_week_reminders();
	if ( $posts_with_reminders ) {
		foreach ( $posts_with_reminders as $post_with_reminder ) {
			$parts = explode( '_', $post_with_reminder->slug );
			$hours = $parts[4];
			if ( isset( $_GET['debug'] ) ) {
				printf( '<div>%s - %s - %s</div>',  esc_html($hours),  esc_html($post_with_reminder->datetime), intval($post_with_reminder->ID) );

			}
			rsvpmaker_reminder_cron( $hours, $post_with_reminder->datetime, $post_with_reminder->ID, $hours, $post_with_reminder->datetime );
		}
	}
}
add_action( 'rsvpmaker_update_table_continue', 'rsvpmaker_update_table_continue' );

function rsvpmaker_week_reminders() {

	global $wpdb;

	$wpdb->show_errors();
	$event_table = get_rsvpmaker_event_table();

	$startfrom = rsvpmaker_get_sql_now();

	$enddate = 'DATE_ADD(NOW(),INTERVAL 1 WEEK)';

	return $wpdb->get_results( $wpdb->prepare("SELECT DISTINCT ID, posts.ID as postID, events.*, date as datetime, date_format(date,'%M %e, %Y') as dateformatted,
	a2.meta_key as slug, a2.meta_value as reminder_post_id
	 FROM %i posts
	 JOIN %i events ON posts.ID =events.event
	 JOIN %i a2 ON posts.ID =a2.post_id AND a2.meta_key LIKE %s
	 WHERE date > %s AND enddate < " . $wpdb->prepare("%s", $enddate) . " AND post_status='publish' ORDER BY date ", $wpdb->posts, $event_table, $wpdb->postmeta, '_rsvp_reminder_msg_%', $startfrom) );

}

function rsvpmaker_update_table_continue() {

	rsvpmaker_event_dates_table_update( );

}

function rsvpmaker_event_dates_table_update( $new = false ) {
	//disable using metadata as the authoratative source of date / end date
	wp_clear_scheduled_hook( 'rsvpmaker_update_table_continue' );
	return;
}

add_action( 'updated_option', 'rsvpmaker_timezone_change_check' );

function rsvpmaker_timezone_change_check( $option_name ) {

	if ( $option_name == 'timezone_string' ) {

		rsvpmaker_consistency_check();

	}

}
function rsvpmaker_consistency_check( $post_id = 0 ) {

	global $default_tz,$wpdb;

	$last_tz = '';

	if ( $post_id ) {

		$sql = $wpdb->prepare("SELECT * FROM %i WHERE event=%d LIMIT 0,100",$wpdb->prefix . "rsvpmaker_event",$post_id);

	} else {

		$sql = $wpdb->prepare("SELECT * FROM %i WHERE date > CURDATE() ORDER BY date LIMIT 0,100",$wpdb->prefix . 'rsvpmaker_event');

	}

	$list = $wpdb->get_results( $sql );

	if ( $list ) {

		foreach ( $list as $event ) {

			$timezone = rsvpmaker_get_timezone_string( $event->event );

			if (!empty($timezone) && (( $timezone != $last_tz ) || ($timezone != $event->timezone) ) ) {

				//rsvpmaker_debug_log($event->event.':'.$timezone.':'.$last_tz,'ID timezone:last tz');

				rsvpmaker_set_timezone( $timezone );

			}

			$last_tz = $timezone;

			$t   = strtotime( $event->date );

			$end = strtotime( $event->enddate );

			//end should not be before the beginning

			if(($end < $t) || ($event->ts_end < $event->ts_start)) {
				$end = $event->ts_end = $t + HOUR_IN_SECONDS;
				
				$wpdb->query($wpdb->prepare( 'UPDATE %i SET ts_end=%d, enddate=%s WHERE event=%d', $wpdb->prefix .'rsvpmaker_event', $end, rsvpmaker_date('Y-m-d H:i:s',$end), $event->event ));
			}

			if ( ( $t != (int) $event->ts_start ) || ( $end != (int) $event->ts_end ) ) {

				
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ts_start=%d, ts_end=%d, timezone=%s WHERE event=%d', $wpdb->prefix . 'rsvpmaker_event', $t, $end, $timezone, $event->event ) );
				delete_transient('rsvpmakers');

			}

			elseif(($timezone != $event->timezone) || strpos($event->timezone,':') ) {

				

				//rsvpmaker_debug_log( $sql, 'consistency set timezone' );

				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET timezone=%s WHERE event=%d', $wpdb->prefix . 'rsvpmaker_event', $timezone, $event->event ) );

			}

			if(empty($event->post_title)) 

			{

				$post = get_post($event->event);

				

				$wpdb->query($wpdb->prepare( 'UPDATE %i SET post_title=%s WHERE event=%d',$wpdb->prefix . 'rsvpmaker_event', $post->post_title, $event->event ));

			}

		}

	}

	if ( $last_tz != $default_tz ) {

		rsvpmaker_set_timezone( $default_tz );

	}

	$event_table = get_rsvpmaker_event_table();

	

	$results = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i posts JOIN %i meta ON posts.ID = meta.post_id WHERE post_type='rsvpmaker' AND meta_key='_sked_Monday' ",$wpdb->posts,$wpdb->postmeta));

	foreach($results as $p) {
		$wpdb->query($wpdb->prepare("update %i set post_type='rsvpmaker_template' WHERE ID=%d ",$wpdb->posts,$p->ID));
	}

}

function rsvpmaker_excerpt_filter($excerpt) {

	global $post;

	if(isset($post->post_type) && (('rsvpmaker' == $post->post_type) || ('rsvpmaker_template' == $post->post_type))) {

		$block = rsvp_date_block($post->ID);

		$excerpt = !empty($block['dateblock']) ? $block['dateblock'] : '';// htmlentities(var_export($block,true)); //get_rsvp_date($post->ID);

		$excerpt .= ' '.rsvpmaker_excerpt_body($post);	

	}

	return $excerpt;

}
function rsvpmaker_excerpt_body($post, $max = 55) {

	$excerpt = '';

if($post->post_excerpt) 

		$excerpt .= '<p>'. esc_html($post->post_excerpt).'</p>';

	else {

		preg_match_all('/<(p|h1|h2|h3)[^>]*>(.+)<\/(p|h1|h2|h3)>/',$post->post_content,$matches);

		$content = implode(' ',$matches[2]);

		if(str_word_count($content) > $max) {

			$words = explode(' ',$content);

			array_splice($words,$max);

			$content = implode(' ',$words).' ...';

		}

		$excerpt .= '<p>'.strip_tags($content).'</p>';

	}

	return $excerpt;

}
function rsvpmaker_excerpt( $post, $show_excerpt = true ) {

	global $rsvp_options, $post;

	$rsvp_on = get_post_meta( $post->ID, '_rsvp_on', true );

	$excerpt = rsvpdateblock();

	if($show_excerpt)
		$excerpt .= rsvpmaker_excerpt_body($post);

	$permalink = get_permalink( $post->ID );

	$rsvplink  = add_query_arg( 'e', '*|EMAIL|*', $permalink ) . '#rsvpnow';

	if ( $rsvp_on ) {

		$excerpt .= sprintf( wp_kses_post($rsvp_options['rsvplink']), esc_url($rsvplink) );

	}

	return $excerpt;

}
function rsvpmaker_get_proximate_events( $where = '', $limit = 100, $output = OBJECT ) {

	global $wpdb;

	$table = get_rsvpmaker_event_table();

	$wpdb->show_errors();

	// Build the base SQL with proper placeholder count
	$sql = "SELECT DISTINCT *, date as datetime, date_format(date,'%M %e, %Y') as dateformatted
	 FROM %i posts
	 JOIN %i events ON posts.ID = events.event 
	 WHERE (date > DATE_SUB(%s, INTERVAL 3 MONTH) AND date < DATE_ADD(%s, INTERVAL 3 MONTH)) AND post_status='publish' ";
	
	$where = ! empty( $where ) ? trim( sanitize_text_field( $where ) ) : '';
	if ( ! empty( $where ) ) {
		$sql .= ' AND ' . $where . ' ';
	}
	$sql .= ' ORDER BY date ASC LIMIT 0, %d';
	$sql = $wpdb->prepare( $sql, $wpdb->posts, $table, rsvpmaker_get_sql_now(), rsvpmaker_get_sql_now(), $limit );
	return $wpdb->get_results( $sql, $output );
}
function rsvpmaker_get_future_events( $where_or_atts = '', $limit = 0, $output = OBJECT, $offset_hours = 0 ) {

	global $offset_hours;
	if(is_numeric($where_or_atts))
		{
			$limit = $where_or_atts;
			$where_or_atts = '';
		}

	if ( is_array( $where_or_atts ) ) {

		$atts             = $where_or_atts;

		$atts['is_array'] = 1;

		$offset_hours     = ( isset( $where_or_atts['offset_hours'] ) ) ? $where_or_atts['offset_hours'] : 0;

	} else {

		$atts = array(

			'where'        => $where_or_atts,

			'limit'        => $limit,

			'offset_hours' => $offset_hours,

		);

	}

	$atts['afternow'] = 1;

	$data = rsvpmaker_upcoming_data( $atts );

	return $data;

}
function rsvpmaker_get_future_events_by_meta( $kv, $limit = '', $output = OBJECT, $offset_hours = 0 ) {
	global $wpdb;

	$wpdb->show_errors();
	$startfrom = rsvpmaker_get_sql_now();
	if ( $offset_hours ) {
		$startfrom = rsvpmaker_date( 'Y-m-d H:i:s', time() - ( HOUR_IN_SECONDS * (int) $offset_hours ) );
	}
	$sql = "SELECT DISTINCT ID, ID as postID, posts.*, events.date as datetime, date_format(date,'%%M %%e, %%Y') as dateformatted, events.enddate, events.display_type, meta.meta_value

	 FROM %i posts

	 JOIN %i events ON posts.ID =events.event

	 JOIN %i meta ON posts.ID =meta.post_id

	 WHERE (events.date > %s OR events.enddate > %s) AND post_status='publish' 

	 AND meta_key=%s ";
	 
	$params = array( $wpdb->posts, $wpdb->prefix . 'rsvpmaker_event', $wpdb->postmeta, $startfrom, $startfrom, $kv['meta_key'] );

	if ( isset( $kv['meta_value'] ) ) {

		$comparison = '=';

		if ( isset( $kv['comparison'] ) ) {
			// Whitelist allowed comparison operators
			$allowed_comparisons = array( '=', '<', '>', '<=', '>=', '!=', '<>' );
			$comparison = in_array( $kv['comparison'], $allowed_comparisons ) ? $kv['comparison'] : '=';
		}

		$sql .= " AND meta_value " . $comparison . " %s";
		$params[] = $kv['meta_value'];

	}
	$sql .= ' ORDER BY events.date ';
	if ( ! empty( $limit ) ) {
		$sql .= ' LIMIT 0, %d';
		$params[] = intval( $limit );

	}
	return $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), $output );

}

function rsvpmaker_count_future_events() {

	global $wpdb;
	$table = get_rsvpmaker_event_table();

	$wpdb->show_errors();
	return $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i events JOIN %i posts ON posts.ID = events.event WHERE date > %s AND post_status='publish' ", $table, $wpdb->posts, rsvpmaker_get_sql_now() ) );

}

function rsvpmaker_count_recent_posts( $blog_weeks_ago = 1 ) {
	global $wpdb;
	$week_ago_stamp = rsvpmaker_strtotime( '-' . $blog_weeks_ago . ' week' );
	return $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*)
	 FROM %i
	 WHERE post_type='post' AND post_status='publish' AND post_date > %s",$wpdb->posts, date( 'Y-m-d H:i:s', $week_ago_stamp )) );
}
function rsvpmaker_get_past_events( $where = '', $limit = 100, $output = OBJECT ) {
	global $wpdb;
	$table = $wpdb->prefix.'rsvpmaker_event';
	$wpdb->show_errors();
	$sql = "SELECT DISTINCT *, date as datetime, date_format(date,'%M %e, %Y') as dateformatted
	 FROM %i posts
	 JOIN %i events ON posts.ID = events.event 
	 WHERE date < %s AND post_status='publish' ";
	
	$where = ! empty( $where ) ? trim( sanitize_text_field( $where ) ) : '';
	if ( ! empty( $where ) ) {
		$sql .= ' AND ' . $where . ' ';
	}
	$sql .= ' ORDER BY date DESC LIMIT 0, %d';
	return $wpdb->get_results( $wpdb->prepare( $sql, $wpdb->posts, $table, rsvpmaker_get_sql_now(), $limit ) );
}
function get_past_rsvp_events( $where = '', $limit = 100, $output = OBJECT ) {
	global $wpdb;

	$table = $wpdb->prefix.'rsvpmaker_event';
	$wpdb->show_errors();
	$sql = "SELECT DISTINCT *, date as datetime, event as ID, date_format(date,'%M %e, %Y') as dateformatted
	 FROM %i WHERE date < %s";
	
	$where = ! empty( $where ) ? trim( sanitize_text_field( $where ) ) : '';
	if ( ! empty( $where ) ) {
		$sql .= ' AND ' . $where . ' ';
	}
	$sql .= ' ORDER BY date DESC LIMIT 0, %d';
	$results = $wpdb->get_results( $wpdb->prepare( $sql, $table, rsvpmaker_get_sql_now(), intval( $limit ) ) );

	return $results;
}
function rsvpmaker_get_events_dropdown($include_drafts = false, $require_rsvp_on = true) {
	$options = '<optiongroup><optgroup label="' . esc_html__( 'Future Events', 'rsvpmaker' ) . '">' . "\n";
	$future = rsvpmaker_get_future_events(50);
	if ( is_array( $future ) ) {
		foreach ( $future as $event ) {
			if ( $require_rsvp_on && !get_post_meta( $event->ID, '_rsvp_on', true ) )
				continue;
			$options .= sprintf( '<option value="%s">%s - %s</option>' . "\n", esc_attr( $event->ID ),  esc_html( $event->post_title ), rsvpmaker_date( 'F j, Y', $event->ts_start ) );
		}

	}
	$options .= '</optiongroup><optiongroup>' . "\n";
	if($include_drafts) {
	$drafts = rsvpmaker_get_future_events( array( 'post_status' => 'draft' ), 50 );
		if ( is_array( $drafts ) ) {
		$options .= '<optgroup label="' . esc_html__( 'Draft Events', 'rsvpmaker' ) . '">' . "\n";
			foreach ( $drafts as $event ) {
			if ( $require_rsvp_on && !get_post_meta( $event->ID, '_rsvp_on', true ) )
				continue;
			$options .= sprintf( '<option value="%s">%s - %s</option>' . "\n", esc_attr( $event->ID ),  esc_html( $event->post_title ), rsvpmaker_date( 'F j, Y', $event->ts_start ) );
			}
		$options .= '</optiongroup><optiongroup>' . "\n";
		}
	}
	$options .= '<optgroup label="' . esc_html__( 'Recent Events', 'rsvpmaker' ) . '">' . "\n";
	$past = rsvpmaker_get_past_events( '', 50 );
	if ( is_array( $past ) ) {
		foreach ( $past as $event ) {
			if ( $require_rsvp_on && !get_post_meta( $event->ID, '_rsvp_on', true ) )
				continue;
			$options .= sprintf( '<option value="%s">%s - %s</option>' . "\n", esc_attr($event->ID),  esc_html( $event->post_title ),  esc_html(rsvpmaker_date( 'F j, Y', intval($event->ts_start) )) );
		}
	}
	else {
		$options .= '<option value="">' . esc_html__( 'No events found', 'rsvpmaker' ) . '</option>' . "\n";
	}
	$options .= '<optiongroup>' . "\n";
	return $options;
}

function is_rsvpmaker_future( $event_id, $offset_hours = 0 ) {

	global $wpdb;
	$rsvpmaker_event = get_rsvpmaker_global($event_id);
	if(isset($rsvpmaker_event->ts_start)){
		$t = time();
		return ($t < $rsvpmaker_event->ts_end || $t < $rsvpmaker_event->ts_start); 
	}
	//fallback
	$table = get_rsvpmaker_event_table();

	$now = rsvpmaker_get_sql_now();

	

	$date = $wpdb->get_var( $wpdb->prepare("SELECT date FROM %i WHERE (date > %s OR enddate > %s) AND event=%d",$table,$now,$now,$event_id) );

	return ( ! empty( $date ) );

}
function rsvpmaker_is_template( $post_id = 0 ) {

	global $post, $wpdb;

	if ( ! $post_id ) {

		if ( isset( $post->ID ) ) {

			$post_id = $post->ID;
		} else {

			return false;

		}

	}
	return get_post_type( $post_id ) == 'rsvpmaker_template';
}
function rsvpmaker_has_template( $post_id = 0 ) {
	global $post;
	if ( ! $post_id ) {
		if ( isset( $post->ID ) ) {
			$post_id = $post->ID;
		} else {

			return false;

		}

	}
	return get_post_meta( $post_id, '_meet_recur', true );
}

function get_rsvpmaker_payment_gateway() {

	global $post, $rsvp_options;

	$active_options = get_rsvpmaker_payment_options();

	if ( ! empty( $post->ID ) ) {

		$choice = get_post_meta( $post->ID, '_payment_gateway', true );

		if ( $choice ) {

			return $choice; // if specified for the event post

		}

	}
	if ( ! empty( $rsvp_options['payment_gateway'] ) ) {
		if ( $rsvp_options['payment_gateway'] == 'stripe' ) { // legacy
			return 'Stripe via WP Simple Pay';

		}
		return $rsvp_options['payment_gateway'];

	}

	// print_r($active_options);

	return $active_options[0]; // if no default specified, grab the first one on the list (Cash or Custom if no others set up)

}
function get_rsvpmaker_payment_options() {
	global $rsvp_options;
	$active_options = array( 'Cash or Custom', 'PayPal REST API', 'Stripe','Both Stripe and PayPal' );
	if ( class_exists( 'Stripe_Checkout_Functions' ) && ! empty( $rsvp_options['stripe'] ) ) {
		$active_options[] = 'Stripe via WP Simple Pay';
	}
	return $active_options;
}
function get_rsvpmaker_stripe_keys_all() {
	$keys = get_option( 'rsvpmaker_stripe_keys' );
	if ( empty( $keys ) ) {
		// older method of setting these options
		$pk = get_option( 'rsvpmaker_stripe_pk' );
		if ( $pk ) {
			if ( strpos( $pk, 'test' ) ) {
				$keys['sandbox_pk'] = $pk;
				$keys['sandbox_sk'] = get_option( 'rsvpmaker_stripe_sk' );
				$keys['mode'] = 'sandbox';
				$keys['notify'] = get_option( 'rsvpmaker_stripe_notify' );
				$keys['pk'] = '';
				$keys['sk'] = '';
			} else {
				$keys['pk'] = $pk;
				$keys['sk'] = get_option( 'rsvpmaker_stripe_sk' );
				$keys['mode'] = 'production';
				$keys['notify'] = get_option( 'rsvpmaker_stripe_notify' );
				$keys['sandbox_pk'] = '';
				$keys['sandbox_sk'] = '';
			}
			update_option( 'rsvpmaker_stripe_keys', $keys );
		}

	}
	if ( empty( $keys ) ) {
		$keys = array(

			'pk'         => '',

			'sk'         => '',

			'sandbox_pk' => '',

			'sandbox_sk' => '',

			'mode'       => '',

			'notify'     => '',

		);

	}

	if(!isset($keys['webhook']))

		$keys['webhook'] = '';

	if(!isset($keys['sandbox_webhook']))

		$keys['sandbox_webhook'] = '';

	return $keys;

}
function get_rsvpmaker_stripe_keys($sandbox = false) {
	$keys = get_rsvpmaker_stripe_keys_all();

	//if set for this specific block

	if($sandbox || (!empty($_GET['sb']) && current_user_can('manage_options'))) {

		$_SESSION['sandbox_override'] = true;

		return array(

			'sk'     => $keys['sandbox_sk'],

			'pk'     => $keys['sandbox_pk'],

			'mode'   => 'sandbox',

			'notify' => $keys['notify'],

		);

	}
	if ( ! empty( $keys['mode'] ) && ( $keys['mode'] == 'production' ) && ! empty( $keys['sk'] ) ) {
		return array(

			'sk'     => $keys['sk'],

			'pk'     => $keys['pk'],

			'mode'   => 'production',

			'notify' => empty($keys['notify']) ? '' : $keys['notify'],

		);
	} elseif ( ! empty( $keys['mode'] ) && ( $keys['mode'] == 'sandbox' ) && ! empty( $keys['sandbox_sk'] ) ) {
		return array(

			'sk'     => $keys['sandbox_sk'],

			'pk'     => $keys['sandbox_pk'],

			'mode'   => 'sandbox',

			'notify' => empty($keys['notify']) ? '' : $keys['notify'],

		);
	} else {

		return false;

	}

}

function rsvpmaker_get_rspmaker_paypal_rest_keys() {
	$paypal_rest_keys = get_option( 'rsvpmaker_paypal_rest_keys' );
	if ( ! is_array( $paypal_rest_keys ) ) {
		$paypal_rest_keys = array();
	}
	if ( empty( $paypal_rest_keys['webhook'] ) ) {
		$paypal_rest_keys['webhook'] = trailingslashit( home_url( 'wp-json/rsvpmaker/v1/paypal_webhook' ) );
	}
	return $paypal_rest_keys;
}

function rsvpmaker_is_post_meta( $post_id, $field ) {
	//todo remove function and references
	return;
	global $wpdb;
	return $wpdb->get_var( $wpdb->prepare("SELECT meta_id FROM %i WHERE meta_key =%s AND post_id=%d",$wpdb->postmeta,$field,$post_id ) );
}

add_action('admin_init','rsvpmaker_trigger_data_check');

function rsvpmaker_trigger_data_check() {

	if(isset($_GET['datacheck']))

		rsvpmaker_data_check();

}
// a data integrity check run on wp_login. prevents null values from being passed to Gutenberg
function rsvpmaker_data_check() {
	global $rsvp_options, $wpdb;

	$wpdb->query( $wpdb->prepare("UPDATE %i SET meta_value=1 WHERE meta_key='_rsvp_rsvpmaker_send_confirmation_email' AND meta_value='on' ",$wpb->postmeta) );
	$wpdb->query( $wpdb->prepare("UPDATE %i SET post_type='rsvpmaker' WHERE post_title LIKE 'Form:%' AND post_type='post' ",$wpdb->posts) );
	$missing = 0;
	$found = 0;
	$defaults = array(
		'calendar_icons'                    => '_calendar_icons',
		'rsvp_to'                           => '_rsvp_to',
		'rsvp_confirm'                      => '_rsvp_confirm',
		'rsvpmaker_send_confirmation_email' => '_rsvp_rsvpmaker_send_confirmation_email',
		'confirmation_include_event'        => '_rsvp_confirmation_include_event',
		'rsvp_instructions'                 => '_rsvp_instructions',
		'rsvp_count'                        => '_rsvp_count',
		'rsvp_count_party'                  => '_rsvp_count_party',
		'rsvp_yesno'                        => '_rsvp_yesno',
		'rsvp_max'                          => '_rsvp_max',
		'login_required'                    => '_rsvp_login_required',
		'show_attendees'                    => '_rsvp_show_attendees',
		'convert_timezone'                  => '_convert_timezone',
		'add_timezone'                      => '_add_timezone',
		'rsvp_form'                         => '_rsvp_form',
	);
		$future = rsvpmaker_get_future_events();
	if ( ! empty( $future ) && is_array( $future ) ) {
		foreach ( $future as $post ) {
			$postlist[] = $post->ID;

		}

	}
		$templates = rsvpmaker_get_templates();
	if ( $templates ) {
		foreach ( $templates as $post ) {
			$postlist[] = $post->ID;

		}

	}
		$allones = false;
		$missingfields = '';
	if ( isset( $postlist ) ) {
		foreach ( $postlist as $post_id ) {
			foreach ( $defaults as $index => $field ) {
				$val = get_post_meta( $post_id, $field, true );
				if ( ! rsvpmaker_is_post_meta( $post_id, $field ) ) {
					update_post_meta( $post_id, $field, $rsvp_options[ $index ] );
					$missingfields .= $post_id . ' missing: ' . $field . ', ';
					$missing++;
				}
				if ( ( $field == '_rsvp_to' ) && is_numeric( $val ) ) {
					$allones = true;
				} else {

					$found++;

				}
				if ( ( $val != 1 ) && ( $val != '1' ) ) {
					$allones = false;

				}

			}
			$form = get_post_meta( $post_id, '_rsvp_form', true );
			if ( ! empty( $form ) && ! is_numeric( $form ) ) {
				$data['post_title'] = 'Form:' . $post_id;
				$data['post_content'] = $form;
				$data['post_status'] = 'publish';
				$data['post_type'] = 'rsvpmaker';
				$data['post_author'] = $post->post_author;
				$form_id = wp_insert_post( $data );
				update_post_meta( $form_id, '_rsvpmaker_special', 'RSVP Form' );
				update_post_meta( $post_id, '_rsvp_form', $form_id );
				$missingfields .= ' fixed non numeric form';
			}

		}

	}

	if ( $allones ) {

			rsvpmaker_set_defaults_all();

	}

}
function rsvpmaker_set_defaults_all( $display = false ) {
	global $rsvp_options, $wpdb;
	$defaults = array(
		'calendar_icons'                    => '_calendar_icons',
		'rsvp_to'                           => '_rsvp_to',
		'rsvp_confirm'                      => '_rsvp_confirm',
		'rsvpmaker_send_confirmation_email' => '_rsvp_rsvpmaker_send_confirmation_email',
		'confirmation_include_event'        => '_rsvp_confirmation_include_event',
		'rsvp_instructions'                 => '_rsvp_instructions',
		'rsvp_count'                        => '_rsvp_count',
		'rsvp_count_party'                  => '_rsvp_count_party',
		'rsvp_yesno'                        => '_rsvp_yesno',
		'rsvp_max'                          => '_rsvp_max',
		'login_required'                    => '_rsvp_login_required',
		'show_attendees'                    => '_rsvp_show_attendees',
		'convert_timezone'                  => '_convert_timezone',
		'add_timezone'                      => '_add_timezone',
		'rsvp_form'                         => '_rsvp_form',
	);
		$postlist = array();
		$future = rsvpmaker_get_future_events();
	if ( $future ) {
		foreach ( $future as $post ) {
			$postlist[] = $post->ID;

		}

	}
		$templates = rsvpmaker_get_templates();
	if ( $templates ) {
		foreach ( $templates as $post ) {
			$postlist[] = $post->ID;

		}

	}
	$output = '';
	if ( $postlist ) {
		foreach ( $postlist as $post_index => $post_id ) {
			foreach ( $defaults as $index => $field ) {
				update_post_meta( $post_id, $field, $rsvp_options[ $index ] );
				if ( $display && ( $post_index == 0 ) ) {
					$output .= '<div>' . $field . ': ' . $rsvp_options[ $index ] . '</div>';

				}

			}

		}

	}
	return $output;
}
function rsvpmaker_set_default_field( $index, $display = false ) {
	global $rsvp_options, $wpdb;
	$defaults = array(
		'calendar_icons'                    => '_calendar_icons',
		'rsvp_to'                           => '_rsvp_to',
		'rsvp_confirm'                      => '_rsvp_confirm',
		'rsvpmaker_send_confirmation_email' => '_rsvp_rsvpmaker_send_confirmation_email',
		'confirmation_include_event'        => '_rsvp_confirmation_include_event',
		'rsvp_instructions'                 => '_rsvp_instructions',
		'rsvp_count'                        => '_rsvp_count',
		'rsvp_count_party'                  => '_rsvp_count_party',
		'rsvp_yesno'                        => '_rsvp_yesno',
		'rsvp_max'                          => '_rsvp_max',
		'login_required'                    => '_rsvp_login_required',
		'show_attendees'                    => '_rsvp_show_attendees',
		'convert_timezone'                  => '_convert_timezone',
		'add_timezone'                      => '_add_timezone',
		'rsvp_form'                         => '_rsvp_form',
	);
		$postlist = array();
		$future = rsvpmaker_get_future_events();
	if ( $future ) {
		foreach ( $future as $post ) {
			$postlist[] = $post->ID;

		}

	}
		$templates = rsvpmaker_get_templates();
	if ( $templates ) {
		foreach ( $templates as $post ) {
			$postlist[] = $post->ID;

		}

	}
	$output = '';
	$field = $defaults[ $index ];
	echo '<h3>Index/Field: ' .  esc_html( $index ) . ':' .  esc_html( $field ) . '</h3>';
	if ( $postlist ) {
		foreach ( $postlist as $post_index => $post_id ) {
			update_post_meta( $post_id, $field, $rsvp_options[ $index ] );
			if ( $display && ( $post_index == 0 ) ) {
				$output .= '<div>' .  esc_html( $field ) . ': ' .  esc_html( $rsvp_options[ $index ] ) . '</div>';

			}

		}

	}
	return $output;
}

function rsvpmaker_cleanup_protected_rsvpemail_ids() {
	global $wpdb;
	$protected_ids = array();

	$option_keys = array(
		'rsvpmailer_default_block_template',
		'rsvpmailer_tx_block_template',
		'rsvpmaker_guest_email_welcome',
	);
	foreach ( $option_keys as $option_key ) {
		$id = (int) get_option( $option_key );
		if ( $id > 0 ) {
			$protected_ids[] = $id;
		}
	}

	$rsvp_options = get_option( 'RSVPMAKER_Options', array() );
	if ( ! empty( $rsvp_options['rsvp_confirm'] ) ) {
		$protected_ids[] = (int) $rsvp_options['rsvp_confirm'];
	}

	$sql        = "SELECT ID FROM $wpdb->posts JOIN $wpdb->postmeta ON $wpdb->posts.ID = $wpdb->postmeta.post_id WHERE meta_key='alt_template' and meta_value=1 ORDER BY ID DESC";
	$alternates = $wpdb->get_col( $sql );
	if ( ! empty( $alternates ) ) {
		foreach ( $alternates as $alternate_id ) {
			$alternate_id = (int) $alternate_id;
			if ( $alternate_id > 0 ) {
				$protected_ids[] = $alternate_id;
			}
		}
	}

	$sql = $wpdb->prepare(
		"SELECT DISTINCT pm.meta_value
		FROM %i pm
		INNER JOIN %i p ON pm.post_id = p.ID
		WHERE p.post_type IN ('rsvpmaker','rsvpmaker_template')
		AND (
			pm.meta_key IN ('_rsvp_confirm','payment_confirmation_message')
			OR pm.meta_key LIKE %s
		)",
		$wpdb->postmeta,
		$wpdb->posts,
		'_rsvp_reminder_msg_%'
	);
	$linked_message_ids = $wpdb->get_col( $sql );
	if ( ! empty( $linked_message_ids ) ) {
		foreach ( $linked_message_ids as $linked_message_id ) {
			$linked_message_id = (int) $linked_message_id;
			if ( $linked_message_id > 0 ) {
				$protected_ids[] = $linked_message_id;
			}
		}
	}

	$protected_ids = array_values( array_unique( array_filter( array_map( 'intval', $protected_ids ) ) ) );

	return $protected_ids;
}

function rsvpmaker_cleanup_old_rsvpemail_candidates( $keep_recent = 5 ) {
	global $wpdb;
	$keep_recent = max( 0, (int) $keep_recent );

	$sql = $wpdb->prepare(
		"SELECT ID, post_title, post_date, post_status
		FROM %i
		WHERE post_type='rsvpemail' AND post_status != 'trash'
		ORDER BY post_date DESC, ID DESC",
		$wpdb->posts
	);
	$all_rsvpemails = $wpdb->get_results( $sql );
	if ( empty( $all_rsvpemails ) || ! is_array( $all_rsvpemails ) ) {
		return array(
			'all'           => array(),
			'keep_ids'      => array(),
			'protected_ids' => array(),
			'delete'        => array(),
		);
	}

	$keep_ids = array();
	if ( $keep_recent > 0 ) {
		$keep_recent_rows = array_slice( $all_rsvpemails, 0, $keep_recent );
		foreach ( $keep_recent_rows as $row ) {
			$keep_ids[] = (int) $row->ID;
		}
	}

	$protected_ids      = rsvpmaker_cleanup_protected_rsvpemail_ids();
	$keep_lookup        = array_fill_keys( array_map( 'intval', $keep_ids ), true );
	$protected_id_map   = array_fill_keys( array_map( 'intval', $protected_ids ), true );
	$deletion_candidates = array();
	foreach ( $all_rsvpemails as $rsvpemail_row ) {
		$id = (int) $rsvpemail_row->ID;
		if ( isset( $keep_lookup[ $id ] ) || isset( $protected_id_map[ $id ] ) ) {
			continue;
		}
		$deletion_candidates[] = $rsvpemail_row;
	}

	return array(
		'all'           => $all_rsvpemails,
		'keep_ids'      => array_values( array_unique( $keep_ids ) ),
		'protected_ids' => array_values( array_unique( $protected_ids ) ),
		'delete'        => $deletion_candidates,
	);
}

add_action( 'rsvpmaker_60_cleanup', 'rsvpmaker_60_cleanup' );
function rsvpmaker_60_cleanup() {
	// remove events more than 60 days old
	global $wpdb;
	$events_table = get_rsvpmaker_event_table();
	$cutoff = strtotime('-60 days');
	$sql = 	$wpdb->prepare(
			"SELECT * FROM $events_table JOIN $wpdb->posts ON $events_table.event = $wpdb->posts.ID WHERE ts_start < %d",
			$cutoff
		);
	$results = $wpdb->get_results($sql);
	foreach ( $results as $event ) {
		// delete the post associated with the old event, along with metadata
		wp_delete_post( $event->ID, true );
		printf('<p>Deleted event post ID %d %s</p>', $event->ID, esc_html( $event->date ));
	}
}

function rsvpmaker_cleanup() {

	global $wpdb;

	$defaults = array(

		'calendar_icons'                    => '_calendar_icons',

		'rsvp_to'                           => '_rsvp_to',

		'rsvp_confirm'                      => '_rsvp_confirm',

		'rsvpmaker_send_confirmation_email' => '_rsvp_rsvpmaker_send_confirmation_email',

		'confirmation_include_event'        => '_rsvp_confirmation_include_event',

		'rsvp_instructions'                 => '_rsvp_instructions',

		'rsvp_count'                        => '_rsvp_count',

		'rsvp_count_party'                  => '_rsvp_count_party',

		'rsvp_yesno'                        => '_rsvp_yesno',

		'rsvp_max'                          => '_rsvp_max',

		'login_required'                    => '_rsvp_login_required',

		'show_attendees'                    => '_rsvp_show_attendees',

		'convert_timezone'                  => '_convert_timezone',

		'add_timezone'                      => '_add_timezone',

		'rsvp_form'                         => '_rsvp_form',

	);
?>

<h1>RSVPMaker Cleanup</h1>

<?php

if ( isset( $_POST['rsvpmaker_60_cleanup'] )) {
	if (  wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
	rsvpmaker_60_cleanup();
	echo '<div class="notice notice-success"><p>Running 60-day cleanup and scheduling it to run weekly</p></div>';
	if ( ! wp_next_scheduled( 'rsvpmaker_60_cleanup' ) ) {
		wp_schedule_event( rsvpmaker_strtotime( 'next sunday 03:30' ), 'weekly', 'rsvpmaker_60_cleanup' );
	}
	}
	else
		echo '<div class="notice notice-error"><p>Nonce verification failed. 60-day cleanup not performed.</p></div>';
}


		$sites = (is_multisite() && current_user_can('manage_network')) ? get_sites() : [];

		foreach($sites as $site) {

			$sql   = $wpdb->prepare("SELECT count(*) FROM %i WHERE post_type='attachment' ",$wpdb->base_prefix.$site->blog_id . "_posts");

			$count = $wpdb->get_var($sql);

			$sortable[$count] = $site->blog_id.':'.$site->domain;

			printf('<h3>%d %s %d files</h3>', intval($site->blog_id),  esc_html($site->domain), intval($count));

		}

		if(!empty($sortable)) {
		krsort($sortable);

		foreach($sortable as $count => $item) {



			if($count > 50)



			printf('<p>%d %s</p>', intval($count),  esc_html($item));



		}

		}

if((isset($_POST['multisite_clean']) || isset($_POST['multisite_remove'])) && current_user_can('manage_network') && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {

	if(isset($_POST['multisite_remove'])) {

		$rows_removed = 0;

		foreach($_POST['multisite_remove'] as $item) {



			$parts = explode(':',$item);



			$sql = $wpdb->prepare("SELECT ID FROM %i WHERE ID=%d",$wpdb->base_prefix.$parts[0].'_posts',$parts[1]);



			if($wpdb->get_var($sql)) {



				$sql = $wpdb->prepare("DELETE FROM %i WHERE ID=%d",$wpdb->base_prefix.$parts[0].'_posts',$parts[1]);



				$r = $wpdb->query($sql);



				$rows_removed++;	



			}



			$sql = $wpdb->prepare("SELECT count(*) FROM %i WHERE post_id=%d",$wpdb->base_prefix.$parts[0].'_postmeta',$parts[1]);



			$meta_count = $wpdb->get_var($sql);



			if($meta_count) {



				$rows_removed += $meta_count;



				$sql = $wpdb->prepare("DELETE FROM %i WHERE post_id=%d",$wpdb->base_prefix.$parts[0].'_postmeta',$parts[1]);



				$r = $wpdb->query($sql);	



			}



		}



		printf('<p>Rows removed: %d </p>', intval($rows_removed));



	}



	else {



		$older = sanitize_text_field($_POST['older_than']);



		$regex = '/^\d{4}-\d{2}-\d{2}$/';



		if ( ! preg_match( $regex, $older ) ) {



			die( 'invalid date' );



		}

?>

		<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">

		<input type="hidden" name="confirm_network_delete" value="1" />

					<?php 



  submit_button( 'Confirm Delete' );  



?>

		<?php 

		wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );



		$sites = get_sites();



		foreach($sites as $site) {



			printf('<h3>%d %s</h3>', intval($site->blog_id),  esc_html($site->domain));



				







				$results = $wpdb->get_results( $wpdb->prepare("SELECT * FROM %i WHERE date < %s ",$wpdb->base_prefix.$site->blog_id . "_rsvpmaker_event",$older) );



				printf( '<p style="color: red;">%d RSVP events older than %s </p>', sizeof($results),  esc_html( $older ) );



				echo '<p>';



				foreach($results as $event)



					printf('<input type="hidden" name="multisite_remove[]" value="%d:%d" /> ', intval($site->blog_id), intval($event->event));



				echo '</p>';



					//}		



		}

?>

	</form>



	<?php 

	}



}

if ( isset( $_POST['rsvpmaker_database_check'] )  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {



	rsvpmaker_cpevent_activate();



	echo '<div class="notice notice-success"><p>Checking that RSVPMaker database tables are properly initialized</p></div>';



	rsvpmaker_event_dates_table_update(true);



	echo '<div class="notice notice-success"><p>Checking that '.esc_attr($wpdb->prefix).'resvpmaker_event table is complete</p></div>';



}

if ( isset( $_POST['rsvpmaker_trash_duplicates'] )  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {

if(!empty($_POST['multisite_dups']) && current_user_can('manage_network')) {
	$sites = wp_get_sites(['number'=>500]);
	foreach($sites as $site) {
		printf('<p>Site: %s</p>', wp_kses_post(var_export($site,true)));
		printf('<p>switch to %s</p>', intval($site['blog_id']));
		switch_to_blog($site['blog_id']);
		printf('<p>blog before %s</p>',  esc_html($wpdb->prefix));
		rsvpmaker_trash_duplicates(!empty($_POST['all']));
		printf('<p>blog after %s</p>',  esc_html($wpdb->prefix));
	}
}
else
rsvpmaker_trash_duplicates(!empty($_POST['all']));

}

	if ( isset( $_POST['reset_defaults'] )  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {

		$result = rsvpmaker_set_defaults_all( true );

		echo '<div class="notice notice-success"><p>Defaults applied to all templates and future events</p></div>';

		echo  esc_html($result);

	}

	if ( isset( $_POST['default_field'] ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {

		$result = '';

		foreach ( $_POST['default_field'] as $field ) {

			$field = sanitize_text_field( $field );

			$result .= rsvpmaker_set_default_field( $field, true );

		}

		echo '<div class="notice notice-success"><p>Defaults applied to all templates and future events for fields shown below.</p></div>';

		echo esc_attr($result);

	}

	if ( isset( $_POST['older_than'] ) ) {

		$older = sanitize_text_field($_POST['older_than']);



		$regex = '/^\d{4}-\d{2}-\d{2}$/';



		if ( ! preg_match( $regex, $older ) ) {



			die( 'invalid date' );

		}

		if ( ! isset( $_POST['confirm'] ) ) {

?>

<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">

<input type="hidden" name="confirm" value="1" />

<input type="hidden" name="older_than" value="<?php 



  echo esc_attr( $older );  



?>



" /> 

<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>



			<?php 



  submit_button( 'Confirm Delete' );  



?>

</form>

<div>Preview</div>

			<?php 

		}

		$sql = $wpdb->prepare("SELECT DISTINCT ID as postID, $wpdb->posts.*, a1.meta_value as datetime,date_format(date,'%M %e, %Y') as dateformatted

	 FROM %i posts

	 JOIN %i events ON posts.ID =events.event

	 WHERE date < %s ",$wpdb->posts,$wpdb->prefix.'rsvpmaker_event', $older );

		$results = $wpdb->get_results( $sql );

		if ( is_array( $results ) ) {

			foreach ( $results as $event ) {

				$deleted = '';

				if ( isset( $_POST['confirm'] )  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {

					wp_delete_post( $event->ID, true );

					$deleted = '<span style="color:red">Deleted</span> ';

				}

				printf( '<div>%s %s %s</div>',  esc_html( $deleted ),  esc_html( $event->post_title ),  esc_html( $event->date ) );

			}



		}



	}

	if ( isset( $_POST['rsvps_older_than'] ) ) {

		$older = sanitize_text_field($_POST['rsvps_older_than']);



		$regex = '/^\d{4}-\d{2}-\d{2}$/';



		if ( ! preg_match( $regex, $older ) ) {



			die( 'invalid date' );



		}

		if ( ! isset( $_POST['confirm'] ) ) {

?>

<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">



<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>

<input type="hidden" name="confirm" value="1" />

RSVPs older than <input type="hidden" name="rsvps_older_than" value="<?php 



  echo esc_attr( $older );  



?>



" /> 

			<?php 



  submit_button( 'Confirm Delete' );  



?>

</form>

			<?php 

		}

		if ( isset( $_POST['confirm'] )  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {



			$wpdb->query( $wpdb->prepare("DELETE FROM %i WHERE timestamp < %s ",$wpdb->prefix . "rsvpmaker",$older) );



			printf( '<p style="color: red;">Deleting RSVPs older than %s </p>',  esc_html($older) );



		} else {



			$sql   = $wpdb->prepare("SELECT count(*) FROM %i WHERE timestamp < %s ",$wpdb->prefix . "rsvpmaker",$older);



			$count = $wpdb->get_var( $sql );



			printf( '<p style="color: red;">%d RSVPs older than %s </p>', $count,  esc_html( $older ) );



		}



	}

	if ( isset( $_POST['keep_recent_rsvpemail'] ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
		$keep_recent = (int) $_POST['keep_recent_rsvpemail'];
		if ( $keep_recent < 0 ) {
			$keep_recent = 0;
		}
		$clean_email_postmeta = ! empty( $_POST['clean_email_postmeta'] );
		$optimize_email_postmeta = ! empty( $_POST['optimize_email_postmeta'] );
		if ( $optimize_email_postmeta ) {
			$clean_email_postmeta = true;
		}

		$cleanup_data         = rsvpmaker_cleanup_old_rsvpemail_candidates( $keep_recent );
		$deletion_candidates  = $cleanup_data['delete'];
		$protected_count      = count( $cleanup_data['protected_ids'] );
		$deletion_count       = count( $deletion_candidates );

		printf(
			'<p>Keeping %d most recent rsvpemail documents and preserving %d template/referenced documents.</p>',
			intval( $keep_recent ),
			intval( $protected_count )
		);

		if ( isset( $_POST['confirm_rsvpemail_delete'] ) ) {
			$deleted = 0;
			$failed  = 0;
			foreach ( $deletion_candidates as $candidate ) {
				$deleted_post = wp_delete_post( (int) $candidate->ID, true );
				if ( $deleted_post ) {
					$deleted++;
				} else {
					$failed++;
				}
			}
			printf( '<p style="color: red;">Deleted %d old rsvpemail documents.</p>', intval( $deleted ) );
			if ( $failed ) {
				printf( '<p style="color: red;">Failed to delete %d documents.</p>', intval( $failed ) );
			}
		} else {
			?>
<form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) ); ?>">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
<input type="hidden" name="keep_recent_rsvpemail" value="<?php echo esc_attr( $keep_recent ); ?>" />
<input type="hidden" name="confirm_rsvpemail_delete" value="1" />
<?php if ( $clean_email_postmeta ) { ?>
<input type="hidden" name="clean_email_postmeta" value="1" />
<?php } ?>
<?php if ( $optimize_email_postmeta ) { ?>
<input type="hidden" name="optimize_email_postmeta" value="1" />
<?php } ?>
<?php submit_button( 'Confirm Delete Old RSVP Email Documents' ); ?>
</form>
			<?php
			printf( '<p style="color: red;">%d old rsvpemail documents are eligible for deletion.</p>', intval( $deletion_count ) );
			if ( $deletion_count > 0 ) {
				foreach ( $deletion_candidates as $candidate ) {
					printf(
						'<div>%d: %s (%s, %s)</div>',
						intval( $candidate->ID ),
						 esc_html( $candidate->post_title ),
						 esc_html( $candidate->post_status ),
						 esc_html( $candidate->post_date )
					);
				}
			}
		}
		if ( isset( $_POST['confirm_rsvpemail_delete'] ) && $clean_email_postmeta ) {
			$sql = $wpdb->prepare(
				"DELETE pm
				FROM %i pm
				INNER JOIN %i p ON pm.post_id = p.ID
				WHERE p.post_type = 'rsvpemail'
				AND (
					pm.meta_key LIKE '%%preview%%'
					OR pm.meta_key LIKE '%%relay%%'
					OR pm.meta_key = 'rsvpmail_sent_postmark'
					OR pm.meta_key LIKE '%%schedule%%'
					OR pm.meta_key LIKE '%%blocked%%'
				)
				AND p.ID NOT IN (
					SELECT ID
					FROM (
						SELECT ID
						FROM %i
						WHERE post_type = 'rsvpemail' AND post_status != 'trash'
						ORDER BY post_date DESC, ID DESC
						LIMIT %d
					) AS latest_keep
				)",
				$wpdb->postmeta,
				$wpdb->posts,
				$wpdb->posts,
				$keep_recent
			);

			$result = $wpdb->query( $sql );
			if ( $result === false ) {
				echo '<p>Query failed: ' .  esc_html( $wpdb->last_error ) . '</p>';
			} else {
				printf( '<p>Email metadata cleaned (%d rows).</p>', intval( $result ) );
			}

			if ( $optimize_email_postmeta ) {
				$optimize_result = $wpdb->query("OPTIMIZE TABLE {$wpdb->postmeta}");
				if ( $optimize_result === false ) {
					echo '<p>Query failed: ' .  esc_html( $wpdb->last_error ) . '</p>';
				} else {
					echo '<p>Optimization query executed successfully.</p>';
				}
			}
		}
	}

	if ( ! empty( $_POST ) ) {

		printf( '<p><a href="%s">Reload form</a></p>', esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) ) );

	} else {



		$minus30 = strtotime( '30 days ago' );

?>

<h2><?php 



   esc_html_e( 'Remove Past Events from Database', 'rsvpmaker' );  



?>



</h2>

<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">



<?php 



  wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );



 esc_html_e( 'Delete events older than', 'rsvpmaker' );  



?>



 <input type="date" name="older_than" value="<?php 



  echo esc_attr( date( 'Y-m-d', $minus30 ) );  



?>



" /> 



<?php 

if(is_multisite() && current_user_can('manage_network')) {



	printf('<p><input type="checkbox" name="multisite_clean" value="1"> Apply to all sites in multisite network.</p>');



}

submit_button( 'Delete' );  



?>

</form>

<h2><?php  esc_html_e( 'Delete Old RSVP Email Data', 'rsvpmaker' ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) ); ?>">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
<p>
<?php  esc_html_e( 'Keep this many most recent rsvpemail documents (templates and referenced confirmation/reminder messages are always preserved):', 'rsvpmaker' ); ?>
<input type="number" name="keep_recent_rsvpemail" value="5" min="0" step="1" />
</p>
<p><label><input type="checkbox" name="clean_email_postmeta" value="1" /> <?php  esc_html_e( 'Clean email metadata', 'rsvpmaker' ); ?></label></p>
<p><label><input type="checkbox" name="optimize_email_postmeta" value="1" /> <?php  esc_html_e( 'Optimize metadata table after emailcleanup', 'rsvpmaker' ); ?></label></p>
<?php submit_button( 'Delete Old RSVP Email Documents' ); ?>
</form>

<h2><?php 



   esc_html_e( 'Remove RSVP Event Registrations from Database', 'rsvpmaker' );  



?>



</h2>

<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">



<?php 



  wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );  



?>

		<?php 



   esc_html_e( 'Delete RSVP event registrations older than', 'rsvpmaker' );  



?>



 <input type="date" name="rsvps_older_than" value="<?php 



  echo esc_attr( date( 'Y-m-d', $minus30 ) );  



?>



" /> 

		<?php 



  submit_button( 'Delete' );  



?>

</form>

<h2><?php 



   esc_html_e( 'Apply Defaults', 'rsvpmaker' );  



?>



</h2>

<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">



<?php 



  wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );  



?>

<p><?php 



   esc_html_e( 'Apply default values from the RSVPMaker Settings screen to all templates and future events', 'rsvpmaker' );  



?>



</p>

<div><input id="all" type="checkbox" name="reset_defaults" value="1" checked="checked" /> <?php 



   esc_html_e( 'All fields', 'rsvpmaker' );  



?>



</div>

		<?php 

		foreach ( $defaults as $index => $field ) {

			printf( '<div><input class="default_field" type="checkbox" name="default_field[]" value="%s" />%s</div>', esc_attr( $index ),  esc_html( $field ) );



		}

?>

		<?php 



  submit_button( 'Reset' );  



?>

</form>

<h2>Check RSVPMaker for Duplicates</h2>

<form method="post" action="<?php 



  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  



?>



">



<?php 

  wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );

?>

<p><input type="radio" name="all" value="1" checked="checked" /> All with same date/time <input type="radio" name="all" value="0" /> All with same date/time and template </p>

<input type="hidden" name="rsvpmaker_trash_duplicates" value="1" /> 

		<?php 
if(is_multisite() && current_user_can('manage_network'))
	echo '<p><input type="checkbox" name="multisite_dups" value="1" /> Check all sites</p>';
submit_button( 'Check Now' );
?>
</form>

<h2>Automatically Delete Past Events Older than 60 Days</h2>
<p>Does not delete RSVPMaker registrations, only event content.</p>
<form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) ); ?>">
<input type="hidden" name="rsvpmaker_60_cleanup" value="1" />
<?php 
wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
submit_button( 'Schedule' );
?>
</form>

<h2>Check RSVPMaker Database Tables</h2>

<form method="post" action="<?php 
  echo esc_url( admin_url( 'tools.php?page=rsvpmaker_cleanup' ) );  
?>">
<?php
  wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
?>
<input type="hidden" name="rsvpmaker_database_check" value="1" /> 
<?php 
submit_button( 'Check Now' );
?>
</form>

<?php 

	$tables = $wpdb->get_results('SHOW TABLES');
	foreach ($tables as $mytable)



	{



		foreach ($mytable as $t) 



		{       



			if(strpos($t,$wpdb->prefix.'rsvp') !== false)

			echo wp_kses_post($t . "<br>");



		}



	}

?>
		<?php 

	}

	// end initial form
}

function rsvpmaker_trash_duplicates( $all = true ) {
	global $wpdb;
	$found = false;

	if($all) {
	echo '<div class="notice notice-success"><p>Checking for duplicates by date/time.</p></div>';
	$sql = $wpdb->prepare("SELECT distinct events.event, posts.ID, events.date 
	FROM %i events JOIN %i posts on events.event=posts.ID LEFT JOIN %i meta ON (events.event=meta.post_id and meta_value LIKE '_role%') LEFT JOIN %i rsvps ON events.event=rsvps.id 
	where date > curdate() and posts.post_status='publish' 
	order by date ASC, (meta.meta_value IS NOT NULL OR rsvps.email IS NOT NULL) DESC, events.event ASC",$wpdb->prefix.'rsvpmaker_event',$wpdb->posts,$wpdb->postmeta,$wpdb->prefix.'rsvpmaker');
	$results = $wpdb->get_results($sql);
	$dupcheck = [];
	foreach($results as $event) {
		if(!empty($dupcheck[$event->date]) && in_array($event->ID,$dupcheck[$event->date]) )
			continue;
		$dupcheck[$event->date][] = $event->ID;
	}

	if(!empty($dupcheck))
	foreach($dupcheck as $date => $check) {

		if(sizeof($check) > 1) {
			$keep = array_shift($check);
			$post = get_post($keep);
			printf("<p>keep %d %s by default for %s, %d other entries</p>", intval($keep),  esc_html($post->post_name),  esc_html($date), intval(sizeof($check)));
			foreach($check as $ch) {
				if($ch != $keep) {
				$found = true;
				$wpdb->query($wpdb->prepare("update %i set post_id=%d where post_id=%d ",$wpdb->postmeta,$keep,$ch));
				$wpdb->query($wpdb->prepare("update %i set event=%d where event=%d",$wpdb->prefix.'rsvpmaker',$keep,$ch));
				printf("<p>delete %d</p>", intval($ch));
				wp_delete_post($ch,false);
				}
			}
		}
	}
	if(!$found)
		echo '<p>No duplicates found</p>';
	return;
	}

	echo '<div class="notice notice-success"><p>Checking for duplicates by date/time and template</p></div>';

	$templates = rsvpmaker_get_templates(); 

	if($templates)

	{
		foreach($templates as $template) {

			printf('<p>Checking %s</p>',  esc_html($template->post_title));

			$sofar = rsvpmaker_get_events_by_template($template->ID);

			if($sofar) {

				$dupcheck = [];

				foreach($sofar as $event) {
					if($event->post_status != 'publish')
						continue;
					if(!empty($dupcheck[$event->date]) && in_array($event->ID,$dupcheck[$event->date]) )
						continue;
					$dupcheck[$event->date][] = $event->ID;
				}

				if(!empty($dupcheck))
				foreach($dupcheck as $date => $check) {
					if(sizeof($check) > 1) {
						$keep = array_shift($check);
						printf("<p>keep %d by default for %s, %d other entries</p>", intval($keep),  esc_html($date), intval(sizeof($check)));
						foreach($check as $ch) {
							if($ch != $keep) {
							$found = true;
							$wpdb->query($wpdb->prepare("update %i set post_id=%d where post_id=%d ",$wpdb->postmeta,$keep,$ch));
							$wpdb->query($wpdb->prepare("update %i set event=%d where event=%d",$wpdb->prefix.'rsvpmaker',$keep,$ch));
							printf("<p>delete %d</p>", intval($ch));
							wp_delete_post($ch,false);
							}
						}
					}

				}



			}

		}

	}
	if(!$found)
		echo '<p>No duplicates found</p>';
}



function rsvp_complex_price( $post_id ) {
	$per = get_post_meta( $post_id, '_per', true );
	if ( empty( $per ) ) {
		return '';

	}
	$complexity = '';
	$complex = false;
	$labels = $prices = 0;
	if(!is_array($per))
		return;
	foreach ( $per as $index => $pricearray ) {
		// $complexity .= $index.': '.var_export($pricearray, true).', ';
		if ( $index == 'unit' ) {
			$labels = sizeof( $pricearray );

		}
		if ( $index == 'price' ) {
				$prices = sizeof( $pricearray );
			foreach ( $pricearray as $index => $price ) {
				$complexity .= $per['unit'][ $index ] . ': ' . $price . ', ';

			}

		}

	}
	if ( isset( $per['price_deadline'] ) ) {
		$complex = true;
		$complexity .= esc_html__( 'Pricing deadlines set in RSVP / Event Options', 'rsvpmaker' ) . '. ';
	}
	if ( isset( $per['price_multiple'] ) ) {
		$complex = true;
		$complexity .= esc_html__( 'Multiple admissions specified in RSVP / Event Options', 'rsvpmaker' ) . '. ';
	}
	if ( $prices > 1 ) {
		$complex = true;

	}
	if ( ! $complex ) {
		return '';

	}
	return $complexity;
}
function rsvpmaker_update_post_meta_unfiltered( $post_id, $meta_key, $meta_value ) {
	global $wpdb;
	if ( is_array( $meta_value ) ) {

		$meta_value = serialize( $meta_value );

	}
	$meta_id = $wpdb->get_var( $wpdb->prepare("SELECT meta_id FROM %i WHERE post_id=%d and meta_key=%s ",$wpdb->postmeta, $post_id, $meta_key) );
	if ( $meta_id ) {
		$wpdb->query( $wpdb->prepare("UPDATE $wpdb->postmeta SET meta_value=%s WHERE meta_id=%d ",$wpdb->postmeta, $meta_value, $meta_id) );
	} else {

		$wpdb->query( $wpdb->prepare("INSERT INTO %i SET meta_value=%s, post_id=%d, meta_key=%s ",$wpdb->postmeta,$meta_value,$post_id,$meta_key) );

	}
}
function rsvpmaker_check_privacy_page() {
	$privacy_page = get_option( 'wp_page_for_privacy_policy' );
	if ( $privacy_page ) {
		$privacy_post = get_post( $privacy_page );
		if ( empty( $privacy_post ) || ( $privacy_post->post_status != 'publish' ) ) {
			$privacy_page = 0;

		}

	}
	return $privacy_page;
}
function rsvpmaker_get_day_array() {
	return array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );
}
function rsvpmaker_get_week_array() {
	return array( 'Varies', 'First', 'Second', 'Third', 'Fourth', 'Last', 'Every','Even','Odd', 'Fifth' );
}
function rsvpmaker_get_template_sked( $post_id, $check_cache = false ) {
	if(!rsvpmaker_is_template($post_id)) {
		return false;
	}
	if($check_cache &&empty($_GET['nocache'])) {
		$expire = time() - DAY_IN_SECONDS;
		$full_sked = get_post_meta( $post_id, '_full_sked', true );
		if ( ! empty( $full_sked ) && is_array($full_sked) && isset($full_sked['timestamp']) && $full_sked['timestamp'] > $expire ) {
			return $full_sked;
		}
	}
	global $wpdb, $rsvp_options;
	$timezone = get_post_meta($post_id,'_timezone',true);
	if(empty($timezone))
		$timezone = get_option('timezone_string');
	$sked['timezone'] = $timezone;
	$sked['timestamp'] = time();
	$week_array = rsvpmaker_get_week_array();
	$day_array = rsvpmaker_get_day_array();
	$sql = $wpdb->prepare("SELECT * FROM %i WHERE post_id=%d AND meta_key LIKE %s", $wpdb->postmeta, $post_id, '_sked_%');
	$skednew = $wpdb->get_results( $sql );
	if ( $skednew ) {
		$dayofweek = array();
		$week = array();
		foreach ( $skednew as $row ) {
			$key = str_replace( '_sked_', '', $row->meta_key );
			if ( in_array( $key, $day_array ) && $row->meta_value ) {
				$dayofweek[] = array_search( $key, $day_array );
			} elseif ( in_array( $key, $week_array ) && $row->meta_value ) {
				$week[] = array_search( $key, $week_array );
			} elseif ( ( $row->meta_key == '_sked_minutes' ) && ( $row->meta_value == '' ) ) {   // fix for corrupted record
					update_post_meta( $post_id, '_sked_minutes', $rsvp_options['defaultmin'] );
			}
			$sked[ $key ] = $row->meta_value;
		}
		// error_log('template sked kv '.$post_id.' '.get_the_title($post_id).' '.var_export($sked,true));

		// If there is no specific week pattern, default schedule behavior to Varies.
		$specific_week = array_values( array_filter( $week, function( $index ) {
			return ( 0 !== intval( $index ) );
		} ) );
		if ( empty( $specific_week ) && ! in_array( 0, $week ) ) {
			$week[] = 0;
			$sked['Varies'] = 1;
			update_post_meta( $post_id, '_sked_Varies', true );
		}

		update_post_meta( $post_id, '_sked_template', true );
		sort( $week );
		sort( $dayofweek );
		$sked['dayofweek'] = $dayofweek;
		// if every is checked, ignore other checks
		$sked['week'] = $week;
		if ( sizeof( $week ) > 1 ) {
			// if every week, other weeks don't count
			if ( in_array( 6, $week ) ) {
				$sked['week'] = array( 6 );
				foreach ( $week_array as $index => $value ) {
					if ( $index != 6 ) {
						update_post_meta( $post_id, '_sked_' . $value, false );
					}
				}
			}
			if ( in_array( 0, $week ) ) { // if any other value is set, Varies doesn't make sense
				$sked['week'] = array_values( array_filter( $sked['week'], function( $index ) {
					return ( 0 !== intval( $index ) );
				} ) );
				update_post_meta( $post_id, '_sked_Varies', false );
			}
		}

		if(empty($sked['start_time']))
		{
			// error_log('adding start time to template '.$post_id.' '.get_the_title($post_id).var_export($sked,true));
			if(empty($sked['hour'])) {
				$sked['start_time'] = $rsvp_options['defaulthour'].':'.$rsvp_options['defaultmin'];
				$t = rsvpmaker_strtotime('today '.$sked['start_time'],$timezone);
				$sked['start_time'] = rsvpmaker_date('H:i:s',$t,$timezone);
				$sked['end'] = rsvpmaker_date('H:i:s',$t + HOUR_IN_SECONDS,$timezone);
			}
			else {
				$sked['start_time'] = $sked['hour'].':'.$sked['minutes'];
				$t = rsvpmaker_strtotime('today '.$sked['start_time'],$timezone);
				$sked['start_time'] = rsvpmaker_date('H:i:s',$t,$timezone);
			}
			// error_log('saving start time to template '.$post_id.' '.get_the_title($post_id).var_export($sked,true));
			// SAVE FIX TO DATABASE so it isn't lost on future reads
			update_post_meta($post_id, '_sked_start_time', $sked['start_time']);
		}

		//sanity check

		$t = rsvpmaker_strtotime($sked['start_time'],$timezone);

		$end = (empty($sked['end'])) ? 0 : rsvpmaker_strtotime($sked['end'],$timezone);

		if($t > $end)

		{

		$end = $t + HOUR_IN_SECONDS;

		update_post_meta($post_id,'_sked_end',$end);

		}
		$sked['end'] = rsvpmaker_date('H:i:s',$end,$timezone);

		//backward compatability

		$parts = explode(':',$sked['start_time']);

		$sked['hour'] = $parts[0];

		$sked['minutes'] = $parts[1];
		update_post_meta( $post_id, '_full_sked', $sked );
		return $sked;
	}

	return false;
}
function rsvpmaker_new_template_schedule( $post_id, $template, $source = '' ) {
	if ( is_array( $template['week'] ) ) {

		$weeks = $template['week'];

		$dows  = ( empty( $template['dayofweek'] ) ) ? array() : $template['dayofweek'];

	} else {

		$weeks[0] = $template['week'];

		$dows[0]  = ( isset( $template['dayofweek'] ) ) ? $template['dayofweek'] : 9; // no day for varies

	}

	$hour     = ( isset( $template['hour'] ) ) ? $template['hour'] : '00';

	$minutes  = ( isset( $template['minutes'] ) ) ? $template['minutes'] : '00';

	$duration = ( isset( $template['duration'] ) ) ? $template['duration'] : '';
	$end = ( isset( $template['end'] ) ) ? $template['end'] : '';
	$stop = ( isset( $template['stop'] ) ) ? $template['stop'] : '';
	$new_template_schedule = rsvpmaker_build_template_schedule( $post_id, $dows, $weeks, $hour, $minutes, $duration, $end, $stop );

	foreach ( $new_template_schedule as $label => $value ) {

		$label = '_sked_' . $label;

		rsvpmaker_update_post_meta_unfiltered( $post_id, $label, $value );

	}

	$new_template_schedule['week']      = $weeks;

	$new_template_schedule['dayofweek'] = $dows;

	return $new_template_schedule;

}
function rsvpmaker_build_template_schedule( $post_id, $dows, $weeks, $hour, $minutes, $duration, $end, $stop ) {
	$weekarray = rsvpmaker_get_week_array();

	foreach ( $weekarray as $index => $label ) {

		$atomic_sked[ $label ] = in_array( $index, $weeks );

	}

		$dayarray = rsvpmaker_get_day_array();

	foreach ( $dayarray as $index => $label ) {

		$atomic_sked[ $label ] = in_array( $index, $dows );

	}
	$atomic_sked['hour'] = ( empty( $hour ) ) ? '00' : $hour;
	$atomic_sked['minutes'] = ( empty( $minutes ) ) ? '00' : $minutes;
	$atomic_sked['stop'] = $stop;
	$atomic_sked['duration'] = $duration;
	$atomic_sked['end'] = $end;
	return $atomic_sked;
}
function rsvpmaker_default_gateway_check( $chosen_gateway ) {
	if ( empty( $chosen_gateway ) || ( $chosen_gateway == 'Cash or Custom' ) ) {
		$paypal_rest_keys = get_option( 'rsvpmaker_paypal_rest_keys' );
		$stripe_keys = get_rsvpmaker_stripe_keys_all();
		$gateway_set = '';
		if ( ! empty( $paypal_rest_keys ) ) {
			foreach ( $paypal_rest_keys as $index => $value ) {
				if ( $index == 'sandbox' ) {
					continue;

				}
				if ( ! empty( $value ) ) {
					$gateway_set = 'PayPal';
					break;
				}

			}

		}
		if ( ! empty( $stripe_keys ) ) {
			foreach ( $stripe_keys as $index => $value ) {
				if ( $index == 'mode' ) {
					continue;

				}
				if ( ! empty( $value ) ) {
					if ( $gateway_set == 'PayPal' ) {
							$gateway_set = 'PayPal or Stripe';
							break;
					} else {
						$gateway_set = 'Stripe';
						break;
					}

				}

			}

		}

	}
	if ( ! empty( $gateway_set ) ) {
		return sprintf( '<p style="color: red; font-weight: bold;">%s %s?</p>', esc_html__( 'Do you want to set the Preferred Payment Gateway to', 'rsvpmaker' ),  esc_html($gateway_set) );

	}
}
/**
 * Signed key for RSVP update/copy links. Deterministic HMAC of event + master RSVP id,
 * so links can be regenerated in any email without storing anything.
 */
function rsvpmaker_update_key( $rsvp_id, $event_id ) {
	return substr( hash_hmac( 'sha256', 'rsvp-update|' . (int) $event_id . '|' . (int) $rsvp_id, wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * True if $key is valid for this master RSVP row and the event ended no more than
 * the grace period ago (default 30 days; filter rsvpmaker_update_key_grace).
 */
function rsvpmaker_update_key_valid( $rsvp_id, $event_id, $key ) {
	if ( ! $rsvp_id || ! $event_id || ! is_string( $key ) || '' === $key ) {
		return false;
	}
	if ( ! hash_equals( rsvpmaker_update_key( $rsvp_id, $event_id ), $key ) ) {
		return false;
	}
	$event = get_rsvpmaker_event( $event_id );
	$end   = ( $event && ! empty( $event->ts_end ) ) ? (int) $event->ts_end : 0;
	$grace = (int) apply_filters( 'rsvpmaker_update_key_grace', 30 * DAY_IN_SECONDS );
	return ( ! $end || time() < $end + $grace );
}

/**
 * Key supplied with the current request: URL/form value first, then key cookie.
 */
function rsvpmaker_request_key( $event_id = 0 ) {
	if ( ! empty( $_REQUEST['k'] ) ) {
		return sanitize_text_field( wp_unslash( $_REQUEST['k'] ) );
	}
	if ( ! empty( $_REQUEST['rsvp_key'] ) ) {
		return sanitize_text_field( wp_unslash( $_REQUEST['rsvp_key'] ) );
	}
	$cookie = 'rsvp_key_' . (int) $event_id;
	return isset( $_COOKIE[ $cookie ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) : '';
}

/**
 * Can the current requester read/modify this RSVP row (which may be a guest row)?
 * Allowed: organizers, the logged-in user whose email is on the row, or a holder of a valid key.
 */
function rsvpmaker_can_modify_rsvp( $target_id, $event_id, $key = null ) {
	global $wpdb;
	$target_id = (int) $target_id;
	$event_id  = (int) $event_id;
	if ( ! $target_id || ! $event_id ) {
		return false;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, event, email, master_rsvp FROM %i WHERE id=%d', $wpdb->prefix . 'rsvpmaker', $target_id ) );
	if ( ! $row || (int) $row->event !== $event_id ) {
		return false;
	}
	if ( is_user_logged_in() ) {
		global $rsvp_options;
		$organizer_cap = ( ! empty( $rsvp_options['report_security'] ) ) ? $rsvp_options['report_security'] : 'edit_others_rsvpemails';
		if ( current_user_can( 'edit_others_rsvpemails' ) || current_user_can( $organizer_cap ) ) {
			return true;
		}
		$user = wp_get_current_user();
		if ( $row->email && $user->user_email && 0 === strcasecmp( $row->email, $user->user_email ) ) {
			return true;
		}
	}
	$root = $row->master_rsvp ? (int) $row->master_rsvp : (int) $row->id;
	if ( null === $key ) {
		$key = rsvpmaker_request_key( $event_id );
	}
	return rsvpmaker_update_key_valid( $root, $event_id, $key );
}

/**
 * True only if $key (a signed link key) authorizes this row; ignores login state.
 * Used to stand in for a stale/cached nonce on update submissions: the key is a stronger credential.
 */
function rsvpmaker_key_grants_access( $target_id, $event_id, $key ) {
	global $wpdb;
	$target_id = (int) $target_id;
	$event_id  = (int) $event_id;
	if ( ! $target_id || ! $event_id || empty( $key ) ) {
		return false;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, event, master_rsvp FROM %i WHERE id=%d', $wpdb->prefix . 'rsvpmaker', $target_id ) );
	if ( ! $row || (int) $row->event !== $event_id ) {
		return false;
	}
	$root = $row->master_rsvp ? (int) $row->master_rsvp : (int) $row->id;
	return rsvpmaker_update_key_valid( $root, $event_id, $key );
}

/**
 * Set the key cookie for a just-saved RSVP so returning visitors can update it.
 */
function rsvpmaker_set_key_cookie( $rsvp_id, $event_id ) {
	if ( headers_sent() || empty( $rsvp_id ) || empty( $event_id ) ) {
		return;
	}
	setcookie( 'rsvp_key_' . (int) $event_id, rsvpmaker_update_key( $rsvp_id, $event_id ), time() + ( 60 * 60 * 24 * 90 ), '/', sanitize_text_field( $_SERVER['SERVER_NAME'] ) );
}

function get_rsvp_id( $email = '' ) {
	global $post, $wpdb, $email_context;
	$rsvp_id = 0;
	if ( isset( $_GET['rsvp'] ) ) {
		$rsvp_id = (int) $_GET['rsvp'];
	} elseif ( isset( $_GET['update'] ) ) {
		$rsvp_id = (int) $_GET['update'];
	} elseif ( isset( $_COOKIE[ 'rsvp_for_' . $post->ID ] ) && ! $email_context ) {
		$rsvp_id = (int) $_COOKIE[ 'rsvp_for_' . $post->ID ];
	} elseif ( is_user_logged_in() && ! empty( $email ) ) {
		$sql = $wpdb->prepare("SELECT id FROM %i WHERE LOWER(email) = LOWER(%s) AND event=%d ORDER BY id DESC",$wpdb->prefix . 'rsvpmaker',$email,$post->ID);
		$rsvp_id = (int) $wpdb->get_var( $sql );
	}
	return $rsvp_id;
}
function get_rsvp_email() {
	global $post, $wpdb, $email_context;
	$email = '';
	global $current_user;
	if ( isset( $_GET['e'] ) ) {
			$email = sanitize_text_field($_GET['e']);
	} elseif ( isset( $_COOKIE[ 'rsvp_for_' . $post->ID ] ) && ! $email_context ) {
			$rsvp_id = (int) $_COOKIE[ 'rsvp_for_' . $post->ID ];
			$sql = $wpdb->prepare('SELECT email FROM %i WHERE id=%d',$wpdb->prefix . 'rsvpmaker',$rsvp_id);
			$email = $wpdb->get_var( $sql );
	} elseif ( is_user_logged_in() ) {
		$email = $current_user->user_email;
	}
	if ( $email && ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
		$email = '';

	}
	return $email;
}

function rsvpmaker_session_profile_cookie_name() {
	return 'rsvpmaker_session_profile';
}

function rsvpmaker_session_profile_save( $profile ) {
	if ( is_admin() || empty( $profile ) || ! is_array( $profile ) ) {
		return;
	}

	$exclude = array(
		'id',
		'event',
		'yesno',
		'participants',
		'user_id',
		'timestamp',
		'owed',
		'amountpaid',
		'fee_total',
		'payingfor',
		'pricechoice',
		'master_rsvp',
		'guestof',
		'details',
		'gift_certificate',
		'is_gift_certificate',
		'multi_event_price',
	);

	$saved = array();
	foreach ( $profile as $name => $value ) {
		$name = sanitize_key( $name );
		if ( empty( $name ) || in_array( $name, $exclude, true ) ) {
			continue;
		}
		if ( is_scalar( $value ) ) {
			$saved[ $name ] = sanitize_text_field( $value );
		}
	}

	if ( empty( $saved ) ) {
		return;
	}

	$payload = rawurlencode( wp_json_encode( $saved ) );
	setcookie( rsvpmaker_session_profile_cookie_name(), $payload, 0, '/', sanitize_text_field( $_SERVER['SERVER_NAME'] ) );
	$_COOKIE[ rsvpmaker_session_profile_cookie_name() ] = $payload;
}

function rsvpmaker_session_profile_get() {
	if ( empty( $_COOKIE[ rsvpmaker_session_profile_cookie_name() ] ) ) {
		return array();
	}

	$raw_cookie = wp_unslash( $_COOKIE[ rsvpmaker_session_profile_cookie_name() ] );
	if ( ! is_string( $raw_cookie ) || ( strlen( $raw_cookie ) > 5000 ) ) {
		return array();
	}

	$json = rawurldecode( $raw_cookie );
	$data = json_decode( $json, true );
	if ( ! is_array( $data ) ) {
		return array();
	}

	$profile = array();
	foreach ( $data as $name => $value ) {
		$name = sanitize_key( $name );
		if ( empty( $name ) || ! is_scalar( $value ) ) {
			continue;
		}
		$profile[ $name ] = sanitize_text_field( $value );
	}

	return $profile;
}

function rsvpmaker_parent( $post_id ) {
	global $wpdb;
	return $wpdb->get_var( $wpdb->prepare("SELECT post_parent FROM %i WHERE ID=%d",$wpdb->posts,$post_id) );
}
function rsvpmaker_get_form_links( $post_id, $t, $parent_tag ) {
	global $rsvp_options;

		$form_id = get_post_meta( $post_id, '_rsvp_form', true );
		if ( empty( $form_id ) ) {
			$form_id = $rsvp_options['rsvp_form'];
		}
		$parent = get_post_parent($form_id);
		$parent_id = isset($parent->ID) ? $parent->ID : 0;
		if($post_id && $parent_id && $post_id == $parent_id) {
			$source = ' (custom for this event)';
			$custom = true;
		}
		elseif($t && $parent_id && $t == $parent_id) {
			$source = ' (inherited from template)';
			$custom = false;
		}
		else {
			$source = ' (default from RSVPMaker Settings)';
			$custom = false;
		}

	$args[] = array(
		'parent' => $parent_tag,
		'id'     => 'rsvp_form',
		'title'  => 'RSVP Form'.$source,
		'href'   => admin_url( 'post.php?post=' . $form_id.'&action=edit&tab=confirmation' ),
		'meta'   => array( 'class' => 'confirmation_reminders' ),
	);
	if($custom) {
		$args[] = array(
			'parent' => 'rsvp_form',
			'id'     => 'rsvp_form_default',
			'title'  => 'Revert to Default Form',
			'href'   => admin_url( '?rsvpmaker_customize=form&action=revert&event_id=' . $post_id ),
			'meta'   => array( 'class' => 'confirmation_reminders' ),
		);
	}
	else {
		$args[] = array(
			'parent' => 'rsvp_form',
			'id'     => 'rsvp_form_customize',
			'title'  => 'Customize Form',
			'href'   => admin_url( '?rsvpmaker_customize=form&action=customize&event_id=' . $post_id.'&source='.$form_id ),
			'meta'   => array( 'class' => 'confirmation_reminders' ),
		);
	}
	return $args;
}
function rsvpmaker_get_conf_links( $post_id, $t, $parent_tag ) {
	global $rsvp_options, $wpdb;
	$label = '';
	$confirm_id = get_post_meta( $post_id, '_rsvp_confirm', true );
	if ( $confirm_id == $rsvp_options['rsvp_confirm'] ) {
		$label = ' (Default)';
	} elseif ( $confirm_id ) {
		$cpost = get_post( $confirm_id );
		if ( empty( $cpost->ID ) ) {
			$confirm_id = $rsvp_options['rsvp_confirm'];

			$label      = ' (Default)';
		} else {
			$parent_id = $cpost->post_parent;
			if ( $parent_id == $t ) {
				$label = ' (From Template)';
			} elseif ( $parent_id != $post_id ) {
				$label = ' (Inherited)';

			}

		}

	} else {
		$confirm_id = $rsvp_options['rsvp_confirm'];
		$label = ' (Default)';
	}
	$args[] = array(
		'parent' => $parent_tag,
		'id'     => 'edit_confirm',
		'title'  => 'Confirmation Message' . $label,
		'href'   => admin_url( 'post.php?action=edit&post=' . $confirm_id . '&back=' . $post_id ),
		'meta'   => array( 'class' => 'rsvpmenu' ),
	);
	$sql = $wpdb->prepare("SELECT * FROM %i WHERE post_id=%d AND meta_key LIKE '_rsvp_reminder_msg_%' ORDER BY meta_key",$wpdb->postmeta,$post_id);
	$results = $wpdb->get_results( $sql );
	if ( $results ) {
		foreach ( $results as $row ) {
			$hours = str_replace( '_rsvp_reminder_msg_', '', $row->meta_key );
			$meta_key = $row->meta_key;
			$type = ( $hours > 0 ) ? 'FOLLOW UP' : 'REMINDER';
			$reminder = rsvp_get_reminder( $post_id, $hours );

			if(empty($reminder->ID))

				continue;
			$parent = (isset($reminder->post_parent)) ? $reminder->post_parent : 0;
			$label = ( $parent != $post_id ) ? ' (from Template)' : '';
			$identifier = 'reminder' . $hours;
			$args[] = array(
				'parent' => $parent_tag,
				'id'     => $identifier,
				'title'  => $type . ' ' . $hours . ' hours' . $label,
				'href'   => admin_url( 'post.php?action=edit&post=' . $reminder->ID ),
				'meta'   => array( 'class' => 'rsvpmenu' ),
			);
		}

	}
	$payconf = get_post_meta( $post_id, 'payment_confirmation_message', true );
	$meta_key = 'payment_confirmation_message';
	if ( !empty( $payconf ) ) {
		$payparent = rsvpmaker_parent( $payconf );
		$label = ( $payparent == $t ) ? ' (from Template)' : '';
		$args[] = array(
			'parent' => $parent_tag,
			'id'     => 'edit_payment_confirmation',
			'title'  => 'Payment Confirmation' . $label,
			'href'   => admin_url( 'post.php?action=edit&post=' . $payconf ),
			'meta'   => array( 'class' => 'rsvpmenu' ),
		);

	}

	return empty($args) ? [] : $args;

}
function rsvpmaker_get_more_related( $post, $post_id, $t, $parent_tag ) {
	global $wpdb, $rsvp_options;
		$confirm_post = rsvp_get_confirm( $post_id, true );
		if($post_id && $post_id == $confirm_post->post_parent) {
			$source = ' (custom for this event)';
			$custom = true;
		}
		elseif($t && $t == $confirm_post->post_parent) {
			$source = ' (inherited from template)';
			$custom = false;
		}
		else {
			$source = ' (default from RSVPMaker Settings)';
			$custom = false;
		}

	$args[] = array(
		'parent' => $parent_tag,
		'id'     => 'confirmation',
		'title'  => 'Confirmation Message'.$source,
		'href'   => admin_url( 'post.php?post=' . $confirm_post->ID.'&action=edit&tab=confirmation' ),
		'meta'   => array( 'class' => 'confirmation_reminders' ),
	);
	if($custom) {
		$args[] = array(
			'parent' => 'confirmation',
			'id'     => 'confirmation_default',
			'title'  => 'Revert to Default Confirmation Message',
			'href'   => admin_url( '?rsvpmaker_customize=confirmation&action=revert&event_id=' . $post_id ),
			'meta'   => array( 'class' => 'confirmation_reminders' ),
		);
	}
	else {
		$args[] = array(
			'parent' => 'confirmation',
			'id'     => 'confirmation_customize',
			'title'  => 'Customize Confirmation Message',
			'href'   => admin_url( '?rsvpmaker_customize=confirmation&action=customize&event_id=' . $post_id.'&source='.$confirm_post->ID ),
			'meta'   => array( 'class' => 'confirmation_reminders' ),
		);
	}
	$forms = rsvpmaker_get_form_links( $post_id, $t, $parent_tag );
	foreach ( $forms as $arg ) {
		$args[] = $arg;

	}
		if('rsvpmaker' == $post->post_type) {

			$args[] = array(
				'parent' => $parent_tag,
				'id'     => 'rsvp_report',
				'title'  => 'RSVP Report',
				'href'   => admin_url( 'edit.php?post_type=rsvpmaker&page=rsvp_report&event=' . $post_id ),
				'meta'   => array( 'class' => 'edit_form' ),
			);	

		}
		if ( $t ) {
			$args [] = array(

				'parent' => $parent_tag,

				'id'     => 'rsvpmaker-edit-template',

				'href'   => admin_url( 'post.php?&post='.$t.'&action=edit' ),

				'title'  => esc_html__( 'Edit Template', 'rsvpmaker' ),

				'meta'   => array( 'class' => 'rsvpmaker-edit-template' ),

			);
			$args [] = array(

				'parent' => $parent_tag,

				'id'     => 'rsvpmaker-switch-template',

				'href'   => admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&apply_target='.$post->ID.'#applytemplate' ),

				'title'  => esc_html__( 'Switch Template', 'rsvpmaker' ),

				'meta'   => array( 'class' => 'rsvpmaker-switch-template' ),

			);
			$args[] = array(

				'parent' => $parent_tag,

				'title'  => esc_html__( 'Update Template Based On Event' ),

				'id'     => 'rsvpmaker-overwrite-template',

				'href'   => admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&override_template=' ) . $t . '&event=' . intval( $post->ID ),

				'meta'   => array( 'class' => 'rsvpmaker-overwrite-template' ),

			);
			$args[] = array(

				'parent' => $parent_tag,

				'title'  => esc_html__( 'New Template Based On Event' ),

				'id'     => 'rsvpmaker-new-template',

				'href'   => admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&new_template=1&event=' . intval( $post->ID ) ),

				'meta'   => array( 'class' => 'rsvpmaker-new-template' ),

			);
		}

		$args[] = array(

				'parent' => $parent_tag,

				'title'  => esc_html__( 'Show QR Code' ),

				'id'     => 'rsvpmaker-qr-code',

				'href'   => add_query_arg( array( 'qr' => 1,  ), get_permalink( $post->ID ) ),

				'meta'   => array( 'class' => 'rsvpmaker-qr-code' ),

		);
		if(current_user_can('manage_options')) {
			$args[] = array(

					'parent' => $parent_tag,

					'title'  => esc_html__( 'View Post Meta' ),

					'id'     => 'rsvpmaker-view-post-meta',

					'href'   => admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_post_meta&post_id=' . $post->ID ),

					'meta'   => array( 'class' => 'rsvpmaker-view-post-meta' ),

			);
		}

		if ( 'rsvpmaker_template' == $post->post_type ) {
			$args[] = array(
				'id'     => 'rsvpmaker_create_update',
				'parent' => $parent_tag,
				'title'  => 'Create / Update',
				'href'   => admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t=' . $post_id ),
				'meta'   => array( 'class' => 'rsvpmaker-create-update' ),
			);
		}
		// rsvpmaker_debug_log($args,'more menu array');
		return $args;
}

function rsvpmaker_post_meta() {
	global $wpdb, $rsvp_options;
	$posts_table = $wpdb->posts;
	$postmeta_table = $wpdb->postmeta;
	if($_GET['post_id']) {
		$post_id = (int) $_GET['post_id'];
		$event = get_rsvpmaker_event( $post_id );
		if(!$event) {
			$post = get_post( $post_id );
		}
	}
	else {
		$future = rsvpmaker_get_future_events(1);
		if($future) {
			$post_id = $future[0]->ID;
		}
	}
	if(!$event && empty($post)) {
		echo 'No match.';
		return;
	}
	$title = $event ? $event->post_title : $post->post_title;
	if($event)
		$title .= ' ' . rsvpmaker_date($rsvp_options['long_date'], $event->ts_start);
	printf('<h2>Metadata for %s</h2>', esc_html( $title ));

	$sql = "SELECT *
			FROM $postmeta_table
			WHERE post_id= $post_id
			ORDER BY meta_id DESC";
	$results = $wpdb->get_results($sql);
	foreach($results as $row) {
		$data = maybe_unserialize($row->meta_value);
		printf('<p>%s: %s</p>', esc_html($row->meta_key), esc_html(is_array($data) ? print_r($data, true) : $data));
	}
}

function rsvpmaker_get_related_documents( $post_id = 0, $query = '' ) {
	global $post, $rsvp_options;

	$backup = $post;

	$args = array();
	if ( isset( $_GET['page'] ) && isset( $_GET['post_id'] ) ) {
		$post_id = (int) $_GET['post_id'];

	}
	if ( $post_id ) {
		$post = get_post( $post_id );
	} elseif ( isset( $post->ID ) ) {
		$post_id = $post->ID;
	} else {

		return array();

	}
	if ( strpos( $_SERVER['REQUEST_URI'], 'edit.php' ) && empty( $_GET['page'] ) ) {
		return array();

	}
	if ( ( $post->post_type != 'rsvpmaker' ) && ( $post->post_type != 'rsvpemail' )  && ( $post->post_type != 'rsvpmaker_template' ) ) {
		return array();

	}
	$t = rsvpmaker_has_template( $post->ID );
	$parent_tag = is_admin() ? 'rsvpmaker_menu' : 'edit'; // front end
	$rsvp_id = rsvpmaker_parent( $post_id );
	if ( ( $query == 'rsvpemail' ) && ! $rsvp_id && ! ( strpos( $post->post_title, 'Default' ) ) ) {

		return array();

	}
	// $parent_tag = (is_admin() && !isset($_GET['page'])) ? 'rsvpmaker_options' : 'edit';
	if ( isset( $post->post_title ) && ( strpos( $post->post_title, 'Default' ) ) ) {
		$args[] = array(
			'id'    => 'rsvpmaker_settings',
			'title' => esc_html__( 'RSVPMaker Settings', 'rsvpmaker' ),
			'href'  => admin_url( 'options-general.php?page=rsvpmaker_settings' ),
			'meta'  => array( 'class' => 'edit-rsvpmaker-options' ),

		);
		if ( ! empty( $_GET['back'] ) ) {
			$rsvp_parent = (int) $_GET['back'];
			$args[] = array(
				'id'    => 'rsvpmaker_parent',
				'title' => esc_html__( 'Edit Event', 'rsvpmaker' ),
				'href'  => admin_url( 'post.php?action=edit&post=' . $rsvp_parent ),
				'meta'  => array( 'class' => 'edit-rsvpmaker' ),
			);
			$args[] = array(
				'id'    => 'view-event',
				'title' => esc_html__( 'View Event', 'rsvpmaker' ),
				'href'  => get_permalink( $rsvp_parent ),
				'meta'  => array( 'class' => 'view' ),
			);
			$parent_tag = 'rsvpmaker_parent';
			$more = rsvpmaker_get_more_related( get_post( $rsvp_parent ), $rsvp_parent, rsvpmaker_has_template( $rsvp_parent ), $parent_tag );
			foreach ( $more as $add ) {
				$args[] = $add;

			}

		}// default used in a post identified by "back"
		return $args;
	} // end this is a default message
	$rsvp_parent = $post->post_parent;
	if ( ! empty( $_GET['back'] ) ) {
		$rsvp_parent = (int) $_GET['back'];
	}
	if ( $rsvp_parent ) {
		$args[] = array(
			'id'    => 'rsvpmaker_parent',
			'title' => esc_html__( 'Edit Event', 'rsvpmaker' ),
			'href'  => admin_url( 'post.php?action=edit&post=' . $rsvp_parent ),
			'meta'  => array( 'class' => 'edit-rsvpmaker' ),
		);
		$parent_tag = 'rsvpmaker_parent';
		$args[] = array(
			'id'    => 'view-event',
			'title' => esc_html__( 'View Event ', 'rsvpmaker' ),
			'href'  => get_permalink( $rsvp_parent ),
			'meta'  => array( 'class' => 'view-event' ),
		);
		$more = rsvpmaker_get_more_related( get_post( $rsvp_parent ), $rsvp_parent, rsvpmaker_has_template( $rsvp_parent ), $parent_tag );
		foreach ( $more as $add ) {
			$args[] = $add;

		}
		return $args;
	}
	if ( ( $post->post_type != 'rsvpmaker' ) && ( $post->post_type != 'rsvpmaker_template' ) ) {
		return array();// no rsvpemail documents unless they have a post parent

	}
	if ( is_admin() && isset( $_GET['page'] ) && ( $_GET['page'] == 'rsvpmaker_details' ) ) {
		$args[] = array(
			'id'    => 'rsvpmaker_options',
			'title' => esc_html__( 'Edit Event', 'rsvpmaker' ),
			'href'  => admin_url( 'post.php?action=edit&post=' . $post_id ),
			'meta'  => array( 'class' => 'edit-rsvpmaker' ),
		);
		$args[] = array(
			'id'    => 'view-event',
			'title' => esc_html__( 'View Event', 'rsvpmaker' ),
			'href'  => get_permalink( $post_id ),
			'meta'  => array( 'class' => 'view' ),
		);
	} elseif ( is_admin() && isset( $_GET['page'] ) ) {
		// a different page
		$args[] = array(
			'id'    => 'rsvpmaker_options',
			'title' => esc_html__( 'Edit Event', 'rsvpmaker' ),
			'href'  => admin_url( 'post.php?action=edit&post=' . $post_id ),
			'meta'  => array( 'class' => 'edit-rsvpmaker' ),
		);
		$args[] = array(
			'id'    => 'view-event',
			'title' => esc_html__( 'View Event', 'rsvpmaker' ),
			'href'  => get_permalink( $post_id ),
			'meta'  => array( 'class' => 'view' ),
		);
	}
	$more = rsvpmaker_get_more_related( $post, $post_id, $t, $parent_tag );
	foreach ( $more as $add ) {
		$args[] = $add;
	}
	return $args;
}
function get_rsvpmaker_authors() {
	$entire_user_list = get_users( 'orderby=display_name' );
	$rsvp_users = array();
	foreach ( $entire_user_list as $user ) {
		if ( $user->has_cap( 'edit_rsvpmakers' ) ) {
			$rsvp_users[] = array(

				'ID'   => $user->ID,

				'name' => $user->display_name,

			);
		}

	}
	return $rsvp_users;
}
function cleanup_rsvpmaker_child_documents() {

	global $wpdb;

	// forms and messages with no event document

	$sql     = $wpdb->prepare("SELECT parent_post.ID, child_post.ID as child_ID, child_post.post_parent
FROM %i as parent_post right join %i as child_post ON parent_post.ID=child_post.post_parent where parent_post.ID IS NULL AND child_post.post_parent",$wpdb->posts,$wpdb->posts);

	$results = $wpdb->get_results( $sql );

	foreach ( $results as $row ) {

		wp_delete_post( $row->child_ID, true );

	}

}
add_filter( 'mailpoet_newsletter_shortcode', 'mailpoet_rsvpmaker_shortcode', 10, 5 );
function mailpoet_rsvpmaker_shortcode( $shortcode, $newsletter, $subscriber, $queue, $newsletter_body ) {

	// always return the shortcode if it doesn't match your own!

	if ( ! strpos( $shortcode, 'rsvpmaker' ) && ! strpos( $shortcode, 'event_listing' ) ) {

		return $shortcode;

	}

	global $email_context;

	$email_context = true;

	$shortcode     = str_replace( 'custom:', '', $shortcode );

	$atts          = shortcode_parse_atts( str_replace( ']', '', str_replace( '[', '', $shortcode ) ) );

	if ( strpos( $shortcode, 'upcoming' ) ) {

		$content = rsvpmaker_upcoming( $atts );

	} elseif ( strpos( $shortcode, 'one' ) ) {

		$content = rsvpmaker_one( $atts );

	}

	if ( strpos( $shortcode, 'next' ) ) {

		$content = rsvpmaker_next( $atts );

	} elseif ( strpos( $shortcode, 'listing' ) ) {

		$content = rsvpmaker_event_listing( $atts );

	} elseif ( strpos( $shortcode, 'youtube' ) ) {

		preg_match( '/(?<!")(https:\/\/www.youtube.com\/watch\?v=|https:\/\/youtu.be\/)([a-zA-Z0-9_\-]+)/', $atts['url'], $match );

		$image   = 'https://img.youtube.com/vi/' . $match[2] . '/mqdefault.jpg';

		$link    = ( empty( $atts['link'] ) ) ? $match[0] : $atts['link'];		

		$content = sprintf( '<p><a href="%s">Watch on YouTube: %s</p><a href="%s" style="text-align: center; padding-top: 130px; height: 640px; width:360px; background-image: url(%s); background-size: contain; background-repeat: no-repeat; margin-left: auto; margin-right: auto; %s"><div><img src="%s" ></div></a>', esc_url($link),  esc_html($link), 'display: block; width: 100%; height: 300px;', esc_url($image), esc_url($link), esc_url(plugins_url('rsvpmaker/images/youtube-button-100px.png')) );

	}

	$content = str_replace( '<h1', '<h1 style="line-height: 1.3" ', $content );

	$content = str_replace( 'class="rsvpmaker-entry-title-link"', 'style="text-decoration: none" ', $content );

	return $content;

}
add_shortcode('rsvpmaker_youtube_email_test','rsvpmaker_youtube_email_test');
function rsvpmaker_youtube_email_test() {

	$content = '<p>The Postmark service for reliable email delivery is active.</p></div>

	<article>

	<div class="entry-content" style="">

	<div id="email-content">
	<!-- editors note goes here -->
<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube wp-embed-aspect-16-9 wp-has-aspect-ratio" style=""><div class="wp-block-embed__wrapper" style="">

<iframe title="5th Anniversary Celebration - Online Presenters Toastmasters"   src="https://www.youtube.com/embed/7H5-oRolU_I?feature=oembed" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>

</div></figure>';

preg_match_all('|<iframe.+src="https://www.youtube.com/embed/([^\?"]+)|is',$content,$matches);

return rsvpmaker_youtube_email($content);// htmlentities(var_export($matches,true));

}
function rsvpmaker_youtube_email($content) {

	//return $content;

	$iframe = '|<iframe.+src="https://www.youtube.com/embed/([^\?"]+).+</iframe>|';

	$content = preg_replace_callback($iframe,function ($match) {

		return empty($match[1]) ? '' : "\n\n".rsvpmaker_YouTubeEmailFormat('https://www.youtube.com/watch?v='.$match[1])."\n\n";

	},$content);

	$pattern = '/(?<!")((?:https:\/\/(?:www\.)?youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|https:\/\/youtu\.be\/)[^\s<]+)/i';

		$content = preg_replace_callback($pattern,function ($match) {

			return empty($match[1]) ? '' : "\n\n".rsvpmaker_YouTubeEmailFormat($match[1])."\n\n";

		},$content);

	return $content;

}
add_shortcode(

	'custom:rsvpmaker_youtube',

	function() {

		return '';

	}

);
function rsvpmaker_mailpoet_email_list_okay( $rsvp ) {

	if ( class_exists( \MailPoet\API\API::class ) ) {

		$mailpoet_api = \MailPoet\API\API::MP( 'v1' );

		$list         = get_option( 'rsvpmaker_mailpoet_list' );

		if ( ! $list ) {

			return;

		}

		$list_ids     = array( $list );

		$mailpoet_api = \MailPoet\API\API::MP( 'v1' );

		$first        = ( empty( $rsvp['first'] ) ) ? '' : $rsvp['first'];

		$last         = ( empty( $rsvp['last'] ) ) ? '' : $rsvp['last'];

		$subscriber   = array(

			'email'      => $rsvp['email'],

			'first_name' => $first,

			'last_name'  => $last,

		);

		try {

			$get_subscriber = $mailpoet_api->getSubscriber( $subscriber['email'] );

		} catch ( \Exception $e ) {

		}

		try {

			if ( ! $get_subscriber ) {

				  // Subscriber doesn't exist let's create one

				  $mailpoet_api->addSubscriber( $subscriber, $list_ids );

			} else {

				// In case subscriber exists just add him to new lists

				$mailpoet_api->subscribeToLists( $subscriber['email'], $list_ids );

			}

		} catch ( \Exception $e ) {

			$error_message = $e->getMessage();

		}

	}

}
function rsvpmaker_sametime( $date, $post_id = 0 ) {
	global $wpdb, $rsvp_options;

	$sql             = $wpdb->prepare( "SELECT * FROM %i posts JOIN %i events ON posts.ID=events.event WHERE post_status='publish' AND ID != %d AND date >= %s AND date < %s + INTERVAL 1 DAY", $wpdb->posts, $wpdb->prefix . 'rsvpmaker_event', $post_id, $date, $date );

	$sametime_events = $wpdb->get_results( $sql );

	$mod             = '';

	if ( $sametime_events ) {

		$label = ( sizeof( $sametime_events ) > 1 ) ? esc_html__( 'Events', 'rsvpmaker' ) : esc_html__( 'Event', 'rsvpmaker' );

		$mod  .= ' <span style="color:red;">* Overwrite ' . $label . ' ' . esc_html__( ' on same date?', 'rsvpmaker' ) . '</span>: ';

		$same  = array();

		foreach ( $sametime_events as $sametime ) {

			$title  = ( empty( $sametime->post_title ) ) ? '?' : $sametime->post_title;
			$title .= ' ' . rsvpmaker_date( $rsvp_options['time_format'], $sametime->ts_start );

			$same[] = sprintf( '<input type="checkbox" name="update_from_template[]" value="%s" id="sametime_%s" class="sametime_checkbox" title="Overwrite"> <a href="%s">%s</a> ', esc_attr($sametime->ID), esc_attr($date), esc_url(admin_url( 'post.php?action=edit&post=' . $sametime->ID )),  esc_html($title) );

		}

		$mod .= implode( ', ', $same );
		$mod = '<p>' . $mod . '</p>';

	}
	return $mod;

}

function rsvpmaker_strftime_format_to_date_format( $strftimeformat ) {

	// It is important to note that some do not translate accurately ie. lowercase L is supposed to convert to number with a preceding space if it is under 10, there is no accurate conversion so we just use 'g'

	$phpdateformat = str_replace(

		array(

			'%a',

			'%A',

			'%d',

			'%e',

			'%u',

			'%w',

			'%W',

			'%b',

			'%h',

			'%B',

			'%m',

			'%y',

			'%Y',

			'%D',

			'%F',

			'%x',

			'%n',

			'%t',

			'%H',

			'%k',

			'%I',

			'%l',

			'%M',

			'%p',

			'%P',

			'%r', /* %I:%M:%S %p */

			'%R', /* %H:%M */

			'%S',

			'%T', /* %H:%M:%S */

			'%X',

			'%z',

			'%Z',

			'%c',

			'%s',

			'%%',

		),

		array(

			'D',

			'l',

			'd',

			'j',

			'N',

			'w',

			'W',

			'M',

			'M',

			'F',

			'm',

			'y',

			'Y',

			'm/d/y',

			'Y-m-d',

			'm/d/y',

			"\n",

			"\t",

			'H',

			'G',

			'h',

			'g',

			'i',

			'A',

			'a',

			'h:i:s A',

			'H:i',

			's',

			'H:i:s',

			'H:i:s',

			'O',

			'T',

			'D M j H:i:s Y', /*Tue Feb 5 00:45:10 2009*/

			'U',

			'%',

		),

		$strftimeformat

	);

	return $phpdateformat;

}
function rsvpmaker_is_url_local( $url ) {

	$host = parse_url( $url, PHP_URL_HOST );
	// Case of an url passed w/o protocol

	if ( $host === null ) {

		$host = $url;

	}
	$ip = gethostbyname( $host );
	return ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );

}
//add_action('after_setup_theme','rsvpmail_editor_style',99999);

/* deprecated */


function rsvpmaker_get_site_members( $blog_id = 0 ) {
	if ( empty( $blog_id ) ) {
		$blog_id = get_current_blog_id();

	}
	return get_users(

		array(

			'blog_id' => $blog_id,

			'orderby' => 'display_name',

		)

	);
}
function rsvpmail_add_problem($email,$code) {

	global $wpdb;

	$table = $wpdb->base_prefix . "rsvpmailer_blocked";

	$email = trim(strtolower($email));

	$sql = $wpdb->prepare("SELECT code FROM %i WHERE email=%s", $table, $email);
	$problem = $wpdb->get_var($sql);

	if('bypass' == $problem) {
		if(isset($_GET['debug']) ) {
			printf('<p>%s: %s</p>',  esc_html($email),  esc_html($problem));
		}
		return;
	}

	if( $problem ) {
		$wpdb->update($table,array('code'=>$code),array('email'=>$email));
	}
	else
	{
		if(isset($_GET['debug']) ) {
			printf('<p>%s add problem problem: %s</p>',  esc_html($email),  esc_html($code));
		}
		$wpdb->insert($table,array('email'=>$email,'code'=>$code));
	}

	do_action('rsvpmail_add_problem',$email,$code);

}
function rsvpmail_remove_problem($email) {

	global $wpdb;

	$table = $wpdb->base_prefix . "rsvpmailer_blocked";

	$email = trim(strtolower($email));

	$wpdb->query($wpdb->prepare("DELETE from {$table} where email LIKE %s ",$email));

	do_action('rsvpmail_remove_problem',$email);

}
function rsvpmail_problem_init() {

	global $wpdb;

	$unsubscribed = get_option('rsvpmail_unsubscribed');

	if(!empty($unsubscribed) && is_array($unsubscribed)) {

		foreach($unsubscribed as $email)

			rsvpmail_add_problem($email,'unsubscribed');

		delete_option('rsvpmail_unsubscribed');

	}

}
function rsvpmail_is_problem($email, $message_type = null) {

	if(strpos($email,'example.com'))
		return $email.' : example.com blocked';

	if(!is_email($email))
		return 'not a valid email';

	$email = sanitize_text_field($email);

	global $wpdb;

	$table = $wpdb->base_prefix . "rsvpmailer_blocked";

	$email = trim(strtolower($email));

	// First check for type-specific unsubscribe if message_type is provided
	if(!empty($message_type)) {
		$sql = $wpdb->prepare("SELECT code FROM %i WHERE email=%s AND message_type=%s", $table, $email, $message_type);
		$code = $wpdb->get_var($sql);
		if(!empty($code) && $code != 'bypass') {
			return $email.': unsubscribed from '.$message_type;
		}
	}

	// Check for all-encompassing blocks (NULL message_type applies to all types)
	$sql = $wpdb->prepare("SELECT code FROM %i WHERE email=%s AND message_type IS NULL", $table, $email);
	$code = $wpdb->get_var($sql);

	if(empty($code))
		$code = apply_filters('rsvpmail_is_problem',$code,$email,$message_type);

	if($code && $code != 'bypass') {
		return $email.': '.$code;
	}

}

/**
 * Check if an email is unsubscribed from a specific message type
 * 
 * @param string $email Email address to check
 * @param string $message_type Message type to check
 * @return bool True if unsubscribed from this message type
 */
function rsvpmail_is_type_unsubscribed($email, $message_type) {
	if(empty($message_type))
		return false;

	global $wpdb;
	$table = $wpdb->base_prefix . "rsvpmailer_blocked";
	$email = trim(strtolower($email));

	$sql = $wpdb->prepare("SELECT code FROM %i WHERE email=%s AND message_type=%s", $table, $email, $message_type);
	$code = $wpdb->get_var($sql);

	return !empty($code) && $code != 'bypass';
}

/**
 * Add a type-specific unsubscribe for an email
 * 
 * @param string $email Email address
 * @param string $message_type Message type to unsubscribe from
 */
function rsvpmail_add_type_unsubscribe($email, $message_type) {
	if(empty($message_type))
		return;

	global $wpdb;
	$table = $wpdb->base_prefix . "rsvpmailer_blocked";
	$email = trim(strtolower($email));

	// Check if already exists
	$sql = $wpdb->prepare("SELECT ID FROM %i WHERE email=%s AND message_type=%s", $table, $email, $message_type);
	$existing = $wpdb->get_var($sql);

	if(empty($existing)) {
		$wpdb->insert($table, array(
			'email' => $email,
			'message_type' => $message_type,
			'code' => 'unsubscribed'
		));
	}

	do_action('rsvpmail_add_type_unsubscribe', $email, $message_type);
}

/**
 * Remove a type-specific unsubscribe for an email
 * 
 * @param string $email Email address
 * @param string $message_type Message type to re-subscribe to
 */
function rsvpmail_remove_type_unsubscribe($email, $message_type) {
	if(empty($message_type))
		return;

	global $wpdb;
	$table = $wpdb->base_prefix . "rsvpmailer_blocked";
	$email = trim(strtolower($email));

	$wpdb->delete($table, array(
		'email' => $email,
		'message_type' => $message_type
	));

	do_action('rsvpmail_remove_type_unsubscribe', $email, $message_type);
}

/**
 * Get all message types an email is unsubscribed from
 * 
 * @param string $email Email address
 * @return array Array of message types (empty if not unsubscribed from any type)
 */
function rsvpmail_get_type_unsubscribes($email) {
	global $wpdb;
	$table = $wpdb->base_prefix . "rsvpmailer_blocked";
	$email = trim(strtolower($email));

	$sql = $wpdb->prepare("SELECT message_type FROM %i WHERE email=%s AND message_type IS NOT NULL", $table, $email);
	$types = $wpdb->get_col($sql);

	return !empty($types) ? $types : array();
}

/**
 * Get all standard message types
 * 
 * @return array Array of message type constants
 */
function rsvpmail_get_standard_message_types() {
	$types = array(
		'rsvp_notification' => __('RSVP Notification', 'rsvpmaker'),
		'rsvp_confirmation' => __('RSVP Confirmation', 'rsvpmaker'),
		'newsletter' => __('Newsletter', 'rsvpmaker'),
		'role_reminder' => __('Role Reminder', 'rsvpmaker'),
		'agenda_email' => __('Agenda Email', 'rsvpmaker'),
		'role_signups_summary' => __('Role Signups Summary', 'rsvpmaker'),
	);

	return apply_filters('rsvpmail_standard_message_types', $types);
}

function rsvpmail_bypass() {
    static $rsvpmail_bypass = null;
    
    if ($rsvpmail_bypass !== null) {
        return $rsvpmail_bypass;
    }
    
    global $wpdb;
    $table = $wpdb->base_prefix . "rsvpmailer_blocked";
    
    // Efficiently fetch a flat array of email addresses directly
    $sql = $wpdb->prepare("SELECT DISTINCT email FROM %i WHERE code = %s AND message_type IS NULL", $table, 'bypass');
    $rsvpmail_bypass = $wpdb->get_col($sql) ?: [];
    
    return $rsvpmail_bypass;
}

function rsvpmaker_make_end_date ($date,$type='',$end='') {

	if ( strpos( $type, '|' ) ) {

		$p           = explode( '|', $type );

		$enddate = date( 'Y-m-d ', strtotime( $date . ' +' . ($p[1] - 1) . ' days' ) );

	} else {

		$enddate = preg_replace( '/\d{2}:\d{2}:\d{2}/', '', $date );

	}

	if(empty($end)) {

		$ts_start = strtotime($date);

		$end = date('H:i', $ts_start+3600);

	}

	$enddate = $enddate .' '.$end;

	//rsvpmaker_debug_log("$date / $type / $end / $enddate","date / type / end / enddate");

	return $enddate;

}
add_filter( 'wp_nav_menu', 'wp_nav_menu_rsvpmaker', 10, 2 );
function wp_nav_menu_rsvpmaker( $menu_html, $menu_args ) {

global $rsvp_options;

	if ( strpos( $menu_html, '#rsvp-' )) {

		preg_match_all('/<li.+#rsvp-([^"]+).+<\/li>/',$menu_html,$match);

		foreach($match[1] as $index => $type) {

			global $rsvp_options;

			if('all' != $type)

				$atts = array('type' => $type);

			else

				$atts = array();

			$events = rsvpmaker_upcoming_data( $atts );
			$date_format = $rsvp_options['short_date'];
			$listings = '';
			if ( is_array( $events ) ) {
				foreach ( $events as $event ) {

					$t = ( $event->ts_start ) ? (int) $event->ts_start : rsvpmaker_strtotime( $event->datetime );
					$dateline = rsvpmaker_date( $date_format, $t ); // rsvpmaker_long_date($event->ID, isset($atts['time']), false);
					$listings .= sprintf( '<li><a href="%s">%s - %s</a></li>' . "\n", esc_url_raw( get_permalink( $event->ID ) ),  esc_html( strip_tags($event->post_title) ),  esc_html($dateline) );

				}

			$menu_html = str_replace($match[0][$index],$listings,$menu_html);

			}	

		}

	}

	return $menu_html;

}
function rsvphoney_ui($return = false) {
	if(isset($_POST['extra_special_discount_code']))
		return;

	$html = '<div class="rsvploginrequired" aria-hidden="true"><p><label>Extra Discount Code</label> <input name="extra_special_discount_code" /></p><p></p></div>';

	if($return)

		return $html;

	echo wp_kses_post($html);

}
function rsvphoney_login() {

	if(!empty($_POST['extra_special_discount_code']))

		rsvphoney_login_now();

}
add_action('admin_init','rsvpmaker_number_events_post',1);

function rsvpmaker_number_events_post() {

	if(!isset($_POST['start_number']))

		{

			//echo 'start number not set';

			return;

		}

	$t = intval($_GET['t']);

	$start_number = intval($_POST['start_number']);

	$starting_with = intval($_POST['starting_with']);

	$on = ($starting_with == 0);

	$events = rsvpmaker_get_events_by_template($t);

	if($events) {

		foreach($events as $event) {

			if($event->ID == $starting_with)

				$on = true;

			if(!current_user_can('edit_post', $event->ID))
				continue;

			if($on) {

				update_post_meta($event->ID,'rsvpeventnumber',$start_number);

				$start_number++;

				}

			}

		}

	update_post_meta($t,'rsvpeventnumber_top',$start_number);

}
function rsvpmaker_number_events_ui($t) {

	$top_number = 0;

	$events = rsvpmaker_get_events_by_template($t);

	$defaultoption = '<option value="0">Next Event</option>';

	$options = '';

	$isset = 1;

	if($events) {

		$isset = get_post_meta($events[0]->ID,'rsvpeventnumber',true);

		if(!$isset)

			$isset = 1;

		foreach($events as $event) {

			$top_number = (int) get_post_meta($event->ID,'rsvpeventnumber',true);

			$current = ($top_number) ? '(currently #'.$top_number.')' : '';

			$options .= sprintf('<option value="%d">%s %s %s</option>', intval($event->ID),  esc_html($event->post_title),  esc_html($event->datetime),  esc_html($current));

			/*

			if($isset && $top_number) {

				$defaultoption = sprintf('<option value="%d" selected="selected">%s (currently #%d)</option>',$event->ID, $event->datetime,$top_number);

			}

			*/

		}

	}
?>
	<h3>Number Events</h3>

	<p><em>This feature is for sequential numbering of events, for example class sessions or meetings since a Toastmasters club was chartered.</em></p>

	<p>To use it, use the form below to set the number of the next event or a selected upcoming event.</p>

	<p>Include the shortcode (placeholder) <code>[rsvpmaker_numbered]</code> with the square brackets included in the text of your event template document, as part of a paragraph or heading (but not the main post title). When you go through the Create / Update routine, that code will then be copied to the event posts for specific dates, each of which will have an event number set. When displayed on the website, that code will be replaced with the event number.</p>

	<?php 
	printf('<form method="post" action="%s"><p>Starting number <input type="number" name="start_number" value="%d"><p>Starting with <select name="starting_with">%s</select></p>', esc_url(admin_url('edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t='.$t)), intval($isset), wp_kses($defaultoption.$options, dcarr_kses_form()));

	submit_button('Add Numbering');

	echo '</form>';

}
function rsvpmaker_numbered () {

	global $post;

	return get_post_meta($post->ID,'rsvpeventnumber',true);

}
add_shortcode('rsvpmaker_numbered','rsvpmaker_numbered');
function rsvpmaker_theme_features_test() {

	$output = '';

	$json = new WP_Theme_JSON_Resolver();

	$jsondata = (array) $json->get_merged_data('theme');

	$p = array_pop($jsondata);

	return '<pre>'.var_export($p['settings'],true).'</p>';

	$p = $p['settings']['color'];

	$palette = $p['palette']['default'];

	if(isset($p['palette']['theme'])) {

		$theme = $p['palette']['theme'];

	}

	else {

		$theme = array();

	}

	foreach($palette as $index => $item) {

		$output .= sprintf('<p>%s %s</p>',  esc_html($index), wp_kses_post(var_export($item,true)));

		if(isset($item['slug'])) {

			$theme_colors[$item['slug']] = $item['color'];

		}

			$theme_colors[$item['slug']] = $item['color'];

	}

	foreach($theme as $index => $item) {

		$output .= sprintf('<p>%s %s</p>',  esc_html($index), wp_kses_post(var_export($item,true)));

		if(isset($item['slug']))

			$theme_colors[$item['slug']] = $item['color'];

	}
	//$output .= '<p> palette: </p><pre>'.var_export($palette,true).'</pre>';

	//$output .= '<p> theme: </p><pre>'.var_export($theme,true).'</pre>';

	$output .= '<p> colors </p><pre>'.var_export($theme_colors,true).'</pre>';
	return $output;
	$p = array_shift($jsondata);

	//rsvpmaker_debug_log($p['settings']['color'],'theme colors');

	$p = $p['settings']['color']['palette'];
	foreach($p as $index => $value_array) {

		foreach($value_array as $index => $item) {

			if($index == 'theme') {

				foreach($item as $subitem) {

					$output .= sprintf('<p>theme item %s</p>', wp_kses_post(var_export($subitem)));

					if(!empty($subitem['slug']))

					$theme_colors[$subitem['slug']] = $subitem['color'];		

				}

			}

			elseif(!empty($item['slug']))

			$theme_colors[$item['slug']] = $item['color'];

		}

	}
	return '<pre>'.var_export($jsondata,true).'</pre>'.$output;

}

add_shortcode('theme_features_test','rsvpmaker_theme_features_test');
//placeholder for deprecated function



//add_filter('rsvpmaker-admin-heading-help','rsvpmaker_admin_heading_help',1,2);
//rsvpmaker_admin_heading(__('Headline','rsvpmaker'),__FUNCTION__,'tag');

function rsvpmaker_admin_heading($headline, $function, $tag='', $sidebar = '') {

if(!empty($tag))

	$function .= '_'.$tag;
?>
<div class="rsvpmaker-admin-heading">

<?php 
$help = apply_filters('rsvpmaker-admin-heading-help','',$function,$tag);

$help .= $sidebar;

//if(!empty($help)) 

	//echo '<div class="rsvpmaker-admin-heading-help" style="float: right; margin-left: 20px; width: 300px; background-color: #FFFFE0; padding-left: 10px; border: thin dotted #000;"><p><strong>Help Resources</strong></p>'.$help.'</div>';
?>
<div class="rsvpmaker-admin-heading-headline" ><h1><?php 

  echo  wp_kses_post($headline);  

?>

</h1></div>

</div>

<?php 
}
//add_action('admin_footer','rsvpmaker_update_help');



add_shortcode('rsvpmailer_bot_shortcode','rsvpmailer_bot_shortcode');

function rsvpmailer_bot_shortcode() {

	$result = rsvpmaker_relay_queue();

	$result .= rsvpmaker_relay_get_pop( 'bot' );

	return $result;

}
function rsvpmaker_receipt() {

	global $post;

	if(!$post || empty($_GET['rsvp_receipt'])) {

		return;

	}

	$rsvp_id = intval($_GET['rsvp_receipt']);

	$receipt_code = get_post_meta($post->ID,'rsvpmaker_receipt_'.$rsvp_id,true);

	if($receipt_code != $_GET['receipt']) {

		wp_die('invalid receipt');

	}

	$sitename = get_option('blogname');

	$rsvpconfirm = sprintf('<h1>%s</h1><h2>%s</h2>',  esc_html($sitename),  esc_html($post->post_title));

	if('rsvpmaker' == $post->post_type) {

	$rsvpconfirm .= rsvpdateblock();

	$rsvpconfirm .= rsvp_get_confirm( $post->ID );

	}

	$rsvpconfirm .= rsvpmaker_guestparty($rsvp_id,true,true);

	rsvpmaker_print_format($rsvpconfirm,'receipt','Receipt: '.$post->post_title.' | '.$sitename);

}

add_action('wp','rsvpmaker_receipt');
function rsvpmaker_print_format($content, $context = '', $title='') {

global $post;

if(!$title && isset($post))

	$title = $post->post_title;
?>
<html>

<head>

	<title><?php 

  echo  esc_html($title);  

?>

</title>

	<style>

		body {padding: 10px;}

		a {text-decoration: none; color: black;}

		.noprint {display: none;}

	</style>

	<?php 

  do_action('rsvpmaker_print_format_head',$context);  

?>
</head>

<body>

<?php 
do_action('rsvpmaker_print_format_top',$context);

echo wp_kses_post($content);

do_action('rsvpmaker_print_format_top',$context);
?>
</body>

</html>

<?php

exit();

}
function rsvpmaker_confirm_payment($rsvp_id, $rsvp_to = '') {

	global $wpdb, $rsvp_options;


	if(empty($rsvp_to))

		$rsvp_to = $rsvp_options['rsvp_to'];

	$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',$wpdb->prefix . 'rsvpmaker',$rsvp_id));

	if(empty($row)) {
		rsvpmaker_log('confirm_payment: RSVP record not found for ID ' . $rsvp_id);
		return false;
	}

	$rsvpdata['rsvpmessage'] = rsvpmaker_guestparty($rsvp_id,true,true);

	$event = null;

	if($row->event) {

		$event = get_rsvpmaker_event($row->event);

		$custom_to = get_post_meta($row->event,'_rsvp_to',true);

		if($custom_to)

			$rsvp_to = $custom_to;

		$rsvpdata['rsvptitle'] = $event->post_title;

		$rsvpdata['rsvpdate'] = rsvpmaker_date($rsvp_options['long_date'],intval($event->ts_start));

	}

	else {

		$rsvpdata['rsvptitle'] = (strpos($rsvpdata['rsvpmessage'],'Gift Certificate')) ? 'Gift Certificate' : 'Payment';

		$rsvpdata['rsvpdate'] = rsvpmaker_date($rsvp_options['long_date']);

	}

	$rsvpdata['email'] = $row->email;

	$rsvpdata['event_id'] = $row->event;

	$rsvpdata['rsvp_id'] = $rsvp_id;

	rsvp_message_via_template ($rsvpdata,'receipt',$event);

	$emails = explode(',',$rsvp_to);

	$rsvpdata['rsvpmessage'] .= sprintf("\n".'<p><a href="%s">RSVP Report</a></p>', esc_url(admin_url('edit.php?post_type=rsvpmaker&page=rsvp_report')));

	$rsvpdata['rsvpmessage'] .= '<p>'.rsvpmaker_signed_up_ajax( $row->event ).'</p>';

	$rsvpdata['rsvpdate'] .= ' (Copy)';

	foreach($emails as $email) {

		$rsvpdata['email'] = trim($email);

		$rsvpdata['rsvp_id'] = 0;

		rsvp_message_via_template ($rsvpdata,'receipt',$event);

	}

	rsvpmaker_log('confirm_payment: Receipt sent for RSVP ID ' . $rsvp_id . ', Email: ' . $row->email);
	return true;

}

function rsvpmaker_event_has_pricing( $event_id ) {
	$event_id = (int) $event_id;
	if ( empty( $event_id ) ) {
		return false;
	}

	$pricing = function_exists( 'rsvp_get_pricing' ) ? rsvp_get_pricing( $event_id ) : get_post_meta( $event_id, 'pricing', true );
	if ( is_array( $pricing ) && ! empty( $pricing ) ) {
		return true;
	}

	$item_prices = get_post_meta( $event_id, '_rsvp_item_prices', true );
	if ( empty( $item_prices ) ) {
		return false;
	}

	$stack = array( $item_prices );
	while ( ! empty( $stack ) ) {
		$current = array_pop( $stack );
		if ( is_object( $current ) ) {
			$current = get_object_vars( $current );
		}
		if ( is_array( $current ) ) {
			foreach ( $current as $value ) {
				if ( is_array( $value ) || is_object( $value ) ) {
					$stack[] = $value;
				} elseif ( is_numeric( $value ) && ( floatval( $value ) > 0 ) ) {
					return true;
				}
			}
		}
	}

	return false;
}

function rsvpmaker_guestparty($rsvp_id, $master = false, $receipt = false) {

	global $post, $wpdb, $rsvp_options;

	$guestparty = '';

	$exclude = array('first','last','id','yesno','event','owed','amountpaid','master_rsvp','guestof','participants','user_id','timestamp','payingfor','fee_total','pricechoice','form_id');
	$pricing_field_slugs = array( 'amountpaid', 'owed', 'fee_total', 'payingfor', 'pricechoice' );

	$strip_generated_suffix = function( $value ) {
		$cleaned = preg_replace( '/([_\-\s])?\d{10,}$/', '', (string) $value );
		return trim( (string) $cleaned, " _-\t\n\r\0\x0B" );
	};

	$normalize = function( $value ) {
		return preg_replace( '/[^a-z0-9]/', '_', strtolower( (string) $value ) );
	};

	$label_map = array();
	if ( function_exists( 'rsvpmaker_report_form_label_to_slug' ) ) {
		$label_to_slug = rsvpmaker_report_form_label_to_slug( ! empty( $post->ID ) ? (int) $post->ID : 0 );
		if ( is_array( $label_to_slug ) ) {
			foreach ( $label_to_slug as $label => $slug ) {
				$slug = (string) $slug;
				if ( '' === $slug ) {
					continue;
				}
				$label_map[ $slug ] = $label;
				$label_map[ $normalize( $slug ) ] = $label;
				$stripped_slug = $strip_generated_suffix( $slug );
				if ( '' !== $stripped_slug ) {
					$label_map[ $stripped_slug ] = $label;
					$label_map[ $normalize( $stripped_slug ) ] = $label;
				}
			}
		}
	}

	$format_detail_lines = function( $row ) use ( $exclude, $label_map, $normalize, $strip_generated_suffix, $pricing_field_slugs ) {
		$detail_lines = '';
		if ( ! is_array( $row ) ) {
			return $detail_lines;
		}

		$consumed = array();
		if ( ! empty( $label_map ) ) {
			$label_to_slug = array();
			if ( function_exists( 'rsvpmaker_report_form_label_to_slug' ) ) {
				$event_id = ! empty( $row['event'] ) ? (int) $row['event'] : 0;
				$label_to_slug = rsvpmaker_report_form_label_to_slug( $event_id );
			}
			if ( is_array( $label_to_slug ) ) {
				foreach ( $label_to_slug as $label => $slug ) {
					$slug = (string) $slug;
					if ( in_array( $normalize( $slug ), $pricing_field_slugs, true ) ) {
						continue;
					}
					$candidates = array(
						$slug,
						$normalize( $slug ),
						$strip_generated_suffix( $slug ),
						$normalize( $strip_generated_suffix( $slug ) ),
					);
					foreach ( $candidates as $candidate ) {
						if ( '' === $candidate || ! isset( $row[ $candidate ] ) || empty( $row[ $candidate ] ) ) {
							continue;
						}
						$detail_lines .= '<br>' .  esc_html( $label ) . ': ' .  esc_html( $row[ $candidate ] );
						$consumed[ $normalize( $candidate ) ] = true;
						break;
					}
				}
			}
		}

		foreach ( $row as $key => $value ) {
			if ( in_array( $key, $exclude, true ) || empty( $value ) ) {
				continue;
			}

			$normalized_key = $normalize( $key );
			if ( isset( $consumed[ $normalized_key ] ) ) {
				continue;
			}

			$stripped_key = $strip_generated_suffix( $key );
			$label = '';
			if ( isset( $label_map[ $key ] ) ) {
				$label = $label_map[ $key ];
			} elseif ( isset( $label_map[ $normalized_key ] ) ) {
				$label = $label_map[ $normalized_key ];
			} elseif ( ( '' !== $stripped_key ) && isset( $label_map[ $stripped_key ] ) ) {
				$label = $label_map[ $stripped_key ];
			} elseif ( ( '' !== $stripped_key ) && isset( $label_map[ $normalize( $stripped_key ) ] ) ) {
				$label = $label_map[ $normalize( $stripped_key ) ];
			}

			if ( '' === $label ) {
				$fallback_key = ( '' !== $stripped_key ) ? $stripped_key : $key;
				$label = ucwords( str_replace( '_', ' ', $fallback_key ) );
			}

			$detail_lines .= '<br>' .  esc_html( $label ) . ': ' .  esc_html( $value );
		}

		return $detail_lines;
	};

	if($master) {

		$guestsql = $wpdb->prepare('SELECT * FROM %i WHERE id=%d ORDER BY id',$wpdb->prefix . 'rsvpmaker',$rsvp_id);

		$row = $wpdb->get_row($guestsql, ARRAY_A);

		$receipt_code = get_post_meta($row['event'],'rsvpmaker_receipt_'.$rsvp_id,true);

		if(!$receipt_code) {

			$receipt_code = wp_generate_password(20,false,false);

			update_post_meta($row['event'],'rsvpmaker_receipt_'.$rsvp_id,$receipt_code);

		}

		if(!$row) {

			return;

		}

		$row = rsvp_row_to_profile( $row );
		$event_has_pricing = ! empty( $row['event'] ) && function_exists( 'rsvpmaker_event_has_pricing' ) ? rsvpmaker_event_has_pricing( (int) $row['event'] ) : false;
		if ( $event_has_pricing && ! empty( $row['fee_total'] ) && ( $row['fee_total'] > 0 ) ) {

			$guestparty .= wp_kses_post($row['payingfor']);

			$currency = ( empty( $rsvp_options['paypal_currency'] ) ) ? 'usd' : strtolower( $rsvp_options['paypal_currency'] );

			if ( $currency == 'usd' ) {

				$currency = '$';

			} elseif ( $currency == 'eur' ) {

				$currency = 'â‚¬';

			}

			else {

				$currency = strtoupper($currency).' ';

			}

			if(isset($_GET['showrow']))

				$guestparty .= var_export($row,true);
			$guestparty .= '<p><strong>Paid: '.$currency.number_format($row['amountpaid'],2).'</strong></p>';
			$owed = $row['fee_total'] - $row['amountpaid'];

			if($owed != $row['owed']) {

				$wpdb->query($wpdb->prepare("UPDATE %i SET owed=%s WHERE id=%d",$wpdb->prefix."rspmaker",$owed,$rsvp_id));

			}

			if($owed > 0) {

				$guestparty .= '<p style="color:red;"><strong>Owed: '.$currency.number_format($row['owed'],2).'</strong></p>';

				$payurl = add_query_arg(array('rsvp'=>$rsvp_id,'e'=>$row['email'],'k'=>rsvpmaker_update_key($rsvp_id,$row['event'])),get_permalink($row['event']));
				$gateway = get_rsvpmaker_payment_gateway();

				if(empty($gateway) || 'Cash or Custom' == $gateway)
					$guestparty .= sprintf('<p><a href="%s" class="noprint wp-block-button__link" target="_blank">%s</a></p>'."\n", esc_url($payurl), esc_html__('Pay Online','rsvpmaker'));

			}

		$guestparty .= sprintf('<p class="noprint"><a href="%s">%s</a></p>', esc_url(add_query_arg(array('rsvp_receipt'=>$rsvp_id,'receipt'=>$receipt_code,'t'=>time()),get_permalink($row['event']))), esc_html__('Print Receipt','rsvpmaker'));
		}
		$guestparty .= '<p>'.$row['first'].' '.$row['last'];
		$guestparty .= $format_detail_lines( $row );

		$guestparty .= '</p>';

		if($row['event'])

			$guestparty .= sprintf('<p class="noprint"><a class="wp-block-button__link" style="background-color: green;" href="%s#rsvpnow">%s</a></p>', esc_url(add_query_arg(array('update'=>$rsvp_id,'e'=>urlencode($row['email']),'t'=>time(),'k'=>rsvpmaker_update_key($rsvp_id,$row['event'])),get_permalink($row['event']))), esc_html__('Update RSVP','rsvpmaker'));

		if(isset($row['gift_certificate']))

			$guestparty .= sprintf('<h1>Gift Certificate Code:<br />%s<h1>',  esc_html($row['gift_certificate']));

		//$guestparty .= var_export($row,true);

	}
	$guestsql = $wpdb->prepare('SELECT * FROM %i WHERE master_rsvp=%d ORDER BY id',$wpdb->prefix . 'rsvpmaker',$rsvp_id);
	if ( $results = $wpdb->get_results( $guestsql, ARRAY_A ) ) {

		$guestparty .= "<h3>Guests</h3>\n";

		foreach($results as $row) {

			$row = rsvp_row_to_profile( $row );

			$guestparty .= '<p>'.$row['first'].' '.$row['last'];
			$guestparty .= $format_detail_lines( $row );

			$guestparty .= '</p>';

		}

	}

	return $guestparty;

}

function rsvpBlockDataOutput($block, $post_id) {

    if(empty($block))

        return;

    $attrs = ($block->attrs) ? json_encode($block->attrs) : '';

	if(!empty($block->innerHTML) || (!empty($block->innerBlocks) && sizeof($block->innerBlocks)) ) {

        $output = sprintf('<!-- wp:%s %s -->',$block->blockName,$attrs)."\n";

        if(!empty($block->innerHTML))

			$output .= $block->innerHTML."\n";

        if(!empty($block->innerBlocks) && is_array($block->innerBlocks) && sizeof($block->innerBlocks)) {

            foreach($block->innerBlocks as $innerblock) {

                $output .= rsvpBlockDataOutput($innerblock,$post_id);

            }

        }

        $output .= sprintf('<!-- /wp:%s -->',$block->blockName)."\n\n";    

    }

    else 

        $output = sprintf('<!-- wp:%s %s /-->',$block->blockName,$attrs)."\n\n";

    return $output;

}
add_filter('the_content','rsvpmaker_show_meta',999,2);
function rsvpmaker_show_meta($content) {

	global $post;

	if(isset($_GET['showmeta']) && current_user_can('manage_options'))

		$content .= '<hr>metadata<hr><pre>'.var_export(get_post_meta($post->ID),true).'</pre>';

	return $content;

}
function rsvpmaker_check_sametime($datetime,$post_id=0) {

	global $wpdb, $rsvp_options;

	$parts = explode(' ',$datetime);

	$dups = array('sametime' => [], 'sameday' => []);

	$event_table = get_rsvpmaker_event_table();

	$sql = $wpdb->prepare("select * from %i events JOIN %i posts ON posts.ID = events.event WHERE date=%s AND event != %d AND post_status='publish' ",$event_table,$wpdb->posts,$datetime,$post_id);

	$results = $wpdb->get_results($sql);

	if($results) {

		foreach($results as $row) {

			$row->prettydate = rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$row->ts_start);

			$row->permalink = get_permalink($row->event);

			$row->edit = admin_url('post.php?action=edit&post='.$row->event);

			$dups['sametime'][] = $row;

		}

	}

	$sql = $wpdb->prepare("select * from %i events JOIN %i posts ON posts.ID = events.event WHERE post_status='publish' AND date!=%s AND event != %d AND date LIKE %s ",$event_table,$wpdb->posts,$datetime,$post_id,$parts[0].'%');

	$results = $wpdb->get_results($sql);

	if($results) {

		foreach($results as $row) {

			$row->prettydate = rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$row->ts_start);

			$row->permalink = get_permalink($row->event);

			$row->edit = admin_url('post.php?action=edit&post='.$row->event);

			$dups['sameday'][] = $row;

		}

	}

	return $dups;

}
function rsvpmaker_testlog($key,$data) {

	if(function_exists('rsvpmaker_testing'))

		set_transient($key,$data,DAY_IN_SECONDS);

}
function rsvp_day_time_check($timestamp, $sked = []) {
	$day = rsvpmaker_date('l', $timestamp);
	if(empty($sked['weeks']) || in_array('Varies',$sked['weeks'])) {
		return true;
	}
	return in_array($day,$sked['days']);
}
function rsvp_x_day_month($timestamp) {

	global $rsvp_options;

	$day = rsvpmaker_date('d', $timestamp);

	$ofmonth = 1 + floor(($day - 1) / 7); // nth day of month

	$suffix = 'th';

	if(1 == $ofmonth)

		$suffix = 'st';

	elseif(2 == $ofmonth)

		$suffix = 'nd';

	return $ofmonth.$suffix .' '.rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$timestamp);

}
function rsvpmaker_export_wp() {

	global $wpdb;

	$events_table = $wpdb->prefix.'rsvpmaker_event';

	$results = $wpdb->get_results($wpdb->prepare("SELECT events.event, events.post_title, events.display_type,events.date,events.enddate, events.ts_start, events.ts_end,events.timezone FROM %i posts JOIN %i events ON posts.ID=events.event",$wpdb->posts,$events_table), ARRAY_A);

	foreach($results as $row) {

		$id = $row['event'];

		unset($row['event']);

		update_post_meta($id,'rsvpmaker_event',$row);

	}

}

/*

re-create events table

*/

function rsvpmaker_import_end() {

	global $wpdb;

	$events_table = $wpdb->prefix.'rsvpmaker_event';

	$sql = $wpdb->prepare("SELECT ID, meta_value FROM %i posts JOIN %i meta ON posts.ID=meta.post_id LEFT JOIN %i events ON posts.ID=events.event WHERE event IS NULL and meta_key='rsvpmaker_event' ",$wpdb->posts,$wpdb->postmeta,$events_table);

	$results = $wpdb->get_results($sql);

	foreach($results as $row) {

		$values = unserialize($row->meta_value);

		$values['event'] = $row->ID;

		$wpdb->insert($events_table,$values);

	}

}
//apply_filters( 'wp_import_existing_post', $post_exists, $post );

add_filter('wp_import_existing_post','rsvpmaker_wp_import_existing_post',10,2);

function rsvpmaker_wp_import_existing_post($post_exists, $post) {

	if($post['post_type'] != 'rsvpmaker')

		return $post_exists;

	return false; // don't exclude multiple events with same tite/post date (may have been created from a template)

}
function rsvpmaker_data_from_document($content) {
    $results = [];
	preg_match_all('/<!--\s+wp\:([a-z0-9\-\/]+)[^>]*?(\{[\s\S]*?\})(?=\s*\/?-->)/i',$content,$matches);
	if(!empty($matches[2]))
    foreach($matches[0] as $index => $m)

        {
            $data = json_decode($matches[2][$index]);
            $data->block_signature = $matches[1][$index];
            $results[] = $data;
        }

    return $results;

}
function rsvpmaker_gift_certificate_create($amount, $atts) {
	global $rsvp_options;
	$code = 'GIFT-'.wp_generate_password(12,false,false);
	update_option($code,$amount);
	if(isset($atts['email'])) {
	$mail['to'] = $atts['email'];
	$mail['from'] = $rsvp_options['rsvp_to'];
	$mail['fromname'] = get_option('blogname');
	$mail['html'] = sprintf('<p>%s: %s</p><p>%s</p><p>%s</p>', esc_html__('Here is the gift certificate code for your purchase.','rsvpmaker'),  esc_html($code), wp_kses_post($atts['description']),  esc_html($atts['name']));
	$mail['subject'] = 'Gift Certificate';
	rsvpmailer($mail);
	$mail['to'] = $rsvp_options['rsvp_to'];
	$mail['subject'] = 'Gift Certificate - copy of confirmation to '.$atts['email'];
	rsvpmailer($mail);
	}
	return $code;
}

function rsvpmaker_gift_certificate($rsvp) {

	if(!empty($rsvp['coupon_code']) && strpos($rsvp['coupon_code'],'GIFT') !== false ) {

		$gift = get_option($rsvp['coupon_code']);

		if($gift)

			$gift = floatval($gift);

		if(empty($rsvp['amountpaid']))

			$rsvp['amountpaid'] = 0.00;

		$owed = $rsvp['fee_total'] - $rsvp['amountpaid'];

		if($owed > $gift)

		{

			$add = $gift;

			$newvalue = 0;

		}

		else {

			//gift certificate is more than amount owed

			$newvalue = $gift - $owed;

			$add = $owed;

		}

		if($newvalue)

			update_option($rsvp['coupon_code'],$newvalue);

		else

			delete_option($rsvp['coupon_code']);

		$rsvp['amountpaid'] += $add;

		rsvpmaker_log('rsvpmaker_gift_certificate apply '.$add.' new value '.$newvalue);
	}
	return $rsvp;

}

function rsvpmaker_the_post($post_object, $context = 'post loaded') {
	//fetches event data for every new rsvpmaker event post
	if('rsvpmaker' == $post_object->post_type) {
		global $wpdb, $rsvpmaker_event, $rsvpmakers;
		$rsvpmakers = get_rsvpmakers();
		if(isset($rsvpmaker_event->event) && $rsvpmaker_event->event == $post_object->ID )
		{
			return $rsvpmaker_event;
		}
		else {
			$found = rsvpmakers_find_match($post_object->ID,$rsvpmakers);
			if($found) {
				return $found;
			}
		}
		$rsvpmaker_event = $wpdb->get_row($wpdb->prepare("SELECT *, event as ID from %i WHERE event=%d",$wpdb->prefix."rsvpmaker_event",$post_object->ID));
		if(!$rsvpmaker_event) // not an event document
			{
				$rsvpmaker_event = (object) array(
					'event'        => $post_object->ID,
					'ts_start'     => 1,
					'ts_end'       => 1,
					'date'         => '',
					'enddate'      => '',
					'display_type' => '',
					'timezone'     => wp_timezone_string(),
				);
			}
		$rsvpmakers[] = $rsvpmaker_event;
		return $rsvpmaker_event;
	}
}

function rsvpmakers_add($event) {
	global $rsvpmaker_event;
	$rsvpmaker_event = $event;
	if(empty($event->ts_start) || empty($event->ts_end))
		return;
	if(empty($event->event) && empty($event->ID))
		return;
	$event_id = (empty($event->ID)) ? $event->event : $event->ID;
	global $rsvpmakers;
	$rsvpmakers = get_rsvpmakers();
	$found = rsvpmakers_find_match($event_id, $rsvpmakers);
	if(!$found) {
		$add = (object) array(
			'event'        => ( empty( $event->event ) ) ? $event->ID : $event->event,
			'ts_start'     => $event->ts_start,
			'display_type' => isset( $event->display_type ) ? $event->display_type : '',
			'timezone'     => isset( $event->timezone ) ? $event->timezone : wp_timezone_string(),
			'date'         => isset( $event->date ) ? $event->date : '',
			'enddate'      => isset( $event->enddate ) ? $event->enddate : '',
		);
		$rsvpmakers[] = $add;
	}
}

function rsvpmakers_find_match($post_id, $rsvpmakers = null) {
	if(!$rsvpmakers)
		$rsvpmakers = get_rsvpmakers();
	foreach($rsvpmakers as $r) {
		if($r->event == $post_id) {
			return $r;
		}
	}
	return false;
}

function get_rsvpmakers() {
	global $rsvpmakers;
	if(empty($rsvpmakers)) {
		$rsvpmakers = get_transient('rsvpmakers');
	}
	if(empty($rsvpmakers) || !is_array($rsvpmakers))
		$rsvpmakers = [];
	return $rsvpmakers;
}

function save_rsvpmakers() {
	global $rsvpmakers;
	if(!empty($rsvpmakers) && is_array($rsvpmakers)) {
		$rsvpmakers = array_filter($rsvpmakers, function ($ev) { return ($ev && !empty($ev->ts_end) && $ev->ts_end > time());} );
		if(sizeof($rsvpmakers) > 20) {
			usort($rsvpmakers, function ($a, $b) { return ($a->ts_start - $b->ts_start);  } );
			$rsvpmakers = array_slice($rsvpmakers,0,20);
		}
		set_transient('rsvpmakers',$rsvpmakers, HOUR_IN_SECONDS);
	}
}

function get_rsvpmaker_global($post_id = 0) {
	if('rsvpmaker' != get_post_type($post_id)) {
		return null;
	}
	global $post, $rsvpmaker_event;
	if(empty($post) && empty($rsvpmaker_event) && !empty($post_id)) {
		$rsvpmaker_event = rsvpmaker_the_post(get_post($post_id),'get_rsvpmaker_global get_post id ' .$post_id);
	}
	elseif(!empty($post) && empty($rsvpmaker_event)) {
		$rsvpmaker_event = rsvpmaker_the_post($post,'get_rsvpmaker_global post object');
	}
	elseif($post_id && !empty($rsvpmaker_event) && ($rsvpmaker_event->event != $post_id)) {
		return null;
	}
	return $rsvpmaker_event;
}

function rsvp_memory_peak_limit($ratio = 0, $log = '') {
	if(!defined('RSVPMAKER_DEBUG') || !defined('WP_MEMORY_LIMIT'))
		return false;
	global $wpdb;
	$peak = memory_get_peak_usage();
	$limit = str_replace('M','',WP_MEMORY_LIMIT) * 1024 * 1024;
	$r = $peak / $limit;
	if($r > $ratio) {
		$last_result = is_array($wpdb->last_result) ? 'array:'.sizeof($wpdb->last_result) : str_replace("\n",' ',var_export($wpdb->last_result,true));
		$description = $log.' '.number_format($r,2).' <strong>'.round($peak/1024/1024,2).'MB of '.WP_MEMORY_LIMIT.'B '.$_SERVER['SERVER_NAME'].$_SERVER['REQUEST_URI']."</strong>\nrequest:".str_replace("\n",' ',var_export($_REQUEST,true))."\nlast query: ".$wpdb->last_query."\nlast result:".$last_result;
		// error_log($description);
		return true;
	}
	else {
		return false;
	}
}
add_action('shutdown','rsvpmaker_peak_memory_check');
function rsvpmaker_peak_memory_check() {
	rsvp_memory_peak_limit(0.9,'shutdown');
}
add_filter('query','rsvpmaker_query_memory_check');
function rsvpmaker_query_memory_check($query) {
	rsvp_memory_peak_limit(0.95,'query '.$query);
	return $query;
}

function rsvpmaker_rewrite_check() {
	$rewrite = get_option( 'rewrite_rules', array() );
	if(isset($rewrite[ 'rsvpmaker/?$']))
		return true;
	if(is_array($rewrite)){
		foreach($rewrite as $key => $value) {
			if(strpos($key,'rsvpmaker') !== false)
				return true;
		}
	}
return false;
}

function rsvpmaker_check_availability($post_id = 0) {
global $wpdb;
$post_id = (int) $post_id;
	$rsvp_max = (int) get_post_meta( $post_id, '_rsvp_max', true );
	if(!$rsvp_max) {	// no limit
		return 'no limit';
	}
	$sql = $wpdb->prepare("SELECT count(*) FROM %i WHERE event=%d AND yesno=1 ORDER BY id DESC",$wpdb->prefix . "rsvpmaker",$post_id);
	$total = (int) $wpdb->get_var( $sql );
	return $rsvp_max - $total;
}

function rsvpmaker_customize_document () {
    if(empty($_GET['rsvpmaker_customize']))
        return;
    $action = sanitize_text_field($_GET['action']);
    $type = sanitize_text_field($_GET['rsvpmaker_customize']);
    $event_id = intval($_GET['event_id']);
    $source = isset($_GET['source']) ? intval($_GET['source']) : 0;
    global $rsvp_options;
    if('confirmation' == $type) {
        if('revert' == $action) {
            //set meta field and redirect
            $confirm_id = $rsvp_options['rsvp_confirm'];
			update_post_meta($event_id,'_rsvp_confirm',$confirm_id);
        }
        elseif('customize' == $action && $source) {
		$confirm_post = get_post( $source );
		if($confirm_post) {
			$updated['post_title'] = 'Confirmation:'.$post->post_title.' ('.$event_id.')';
			$updated['post_type'] = 'rsvpemail';
			$updated['post_author'] = $current_user->ID;
			$updated['post_content'] = $confirm_post->post_content;
			$updated['post_status'] = 'publish';
			$updated['post_parent'] = $event_id;
			$confirm_id = wp_insert_post($updated);
			update_post_meta($event_id,'_rsvp_confirm',$confirm_id);
		}

        }
        if($confirm_id) {
            wp_safe_redirect(admin_url('post.php?post='.$confirm_id.'&action=edit'));
        }
    }
    if('form' == $type) {
        if('revert' == $action) {
            //set meta field and redirect
            $form_id = $rsvp_options['rsvp_form'];
			update_post_meta($event_id,'_rsvp_form',$form_id);
        }
        elseif('customize' == $action && $source) {
		$form_post = get_post( $source );
		if($form_post) {
			$updated['post_title'] = 'Form:'.$post->post_title.' ('.$event_id.')';
			$updated['post_type'] = 'rsvpemail';
			$updated['post_author'] = $current_user->ID;
			$updated['post_content'] = $form_post->post_content;
			$updated['post_status'] = 'publish';
			$updated['post_parent'] = $event_id;
			$form_id = wp_insert_post($updated);
			update_post_meta($event_id,'_rsvp_form',$form_id);
		}

        }
        if($form_id) {
            wp_safe_redirect(admin_url('post.php?post='.$form_id.'&action=edit'));
        }
    }
}

function rsvpmaker_options ($post_id) {
	wp_safe_redirect(admin_url('post.php?post='.$post_id.'&action=edit'));
}

// Restored for cross-plugin compatibility.
function rsvpmaker_edit_link( $post_id, $label = '', $new = false ) {

	if ( empty( $post_id ) ) {

		return 'not set';

	}

	$title = get_the_title( $post_id );

	if ( empty( $label ) ) {

		$label = $title;

	}

	if ( ! $title ) {

		return $label . ' not found';

	}

	if ( current_user_can( 'edit_post', $post_id ) ) {

		$blank = ( $new ) ? ' target="_blank" ' : '';

		return '<a href="' . admin_url( 'post.php?post=' . $post_id . '&action=edit' ) . '" ' . $blank . '>' . $label . '</a>';

	} else {

		return $label . ' (' . esc_html__( 'You cannot edit', 'rsvpmaker' );

	}

}


// Restored for cross-plugin compatibility.
function rsvpmaker_long_date( $post_id, $and_time = false, $end_time = false ) {

	global $rsvp_options, $wpdb;

	if ( ! strpos( $rsvp_options['time_format'], 'T' ) && get_post_meta( $post_id, '_add_timezone', true ) ) {

		$rsvp_options['time_format'] .= ' T';

	}

	$event_table = $wpdb->prefix . 'rsvpmaker_event';

	$sql         = $wpdb->prepare("SELECT * FROM %i where event=%d",$event_table,$post_id);

	$timerow     = $wpdb->get_row( $sql );

	if ( empty( $timerow ) ) {

		return;

	}

	if ( ! $timerow->display_type || ( $timerow->display_type == 'allday' ) ) {

		$end_time = false;

	}

	if ( $timerow->display_type == 'allday' ) {

		$and_time = false;

	}
	$output          = $start_date = rsvpmaker_date( $rsvp_options['long_date'], (int) $timerow->ts_start );

	if($and_time) {

		$time_format = $rsvp_options['time_format'];

		$time        = rsvpmaker_date( $time_format, (int) $timerow->ts_start );

		$output     .= ' ' . $time;

	}

	if ( $end_time && ! empty( $timerow->ts_end ) ) {

		$end_date = rsvpmaker_date( $rsvp_options['long_date'], (int) $timerow->ts_end );

		if ( ( $end_date != $start_date ) || $and_time ) {

			$output .= ' ' . esc_html__( 'to', 'rsvpmaker' ) . ' ';

		}

		if ( $end_date != $start_date ) {

			$output .= $end_date . ' ';

		}

		if ( $and_time ) {

			$time    = rsvpmaker_date( $time_format, (int) $timerow->ts_end );

			$output .= ' ' . $time;

		}

	}

	return $output;

}


// Restored for cross-plugin compatibility.
function rsvpmaker_prettydate($t, $type = 'long_date') {

	global $rsvp_options;

	$format = (isset($rsvp_options[$type])) ? $rsvp_options[$type] : $rsvp_options['long_date'];

	return rsvpmaker_date($format,intval($t));

}


// Restored for cross-plugin compatibility.
function rsvpmaker_strftime( $date_format = '', $t = null ) {

	return rsvpmaker_date( $date_format, $t );

}


// Migrated from rsvpmaker-plugabble.php
function rsvpmaker_sanitize_array_vars($array) {
	if(!is_array($array))
		return false;
	foreach($array as $index => $var) {
		if(is_array($var))
			$var = array_map('sanitize_text_field',$var);
		else
			$var = sanitize_text_field($var);
		$array[$index] = $var;
	}
	return $array;
}


function rsvpmaker_localdate() {

	if ( empty( $_REQUEST['action'] ) || $_REQUEST['action'] != 'rsvpmaker_localstring' ) {

		return;
	}
	if(!wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
		return;

	$output = '';

	global $rsvp_options;

	if ( ! empty( $_REQUEST['localstring'] ) ) {

		preg_match( '/(.+:00 ).+\(([^)]+)/', sanitize_text_field($_REQUEST['localstring']), $matches );

		$tf = str_replace( 'T', '', $rsvp_options['time_format'] );

		$t = rsvpmaker_strtotime( $matches[1] );

		$output = rsvpmaker_date( $rsvp_options['long_date'], $t ) . ' ' . rsvpmaker_date( $tf, $t ) . ' ' . $matches[2];

	}

	echo wp_kses_post($output);

	wp_die();

}


function is_rsvpmaker() {
	global $post;

	if ( ! $post ) {

		return false;

	}

	return ( 'rsvpmaker' === get_post_type( $post->ID ) );
}

// Cache invalidation hooks for event data
function rsvpmaker_invalidate_event_cache( $post_id ) {
	if ( 'rsvpmaker' !== get_post_type( $post_id ) ) {
		return;
	}
	
	wp_cache_delete('rsvpmaker_event_' . intval($post_id));
	wp_cache_delete('rsvpmaker_future_events');
	wp_cache_delete('rsvp_event_timestamps');
	wp_cache_delete('rsvp_past_event_timestamps');
}

add_action('save_post_rsvpmaker', 'rsvpmaker_invalidate_event_cache');
add_action('delete_post', 'rsvpmaker_invalidate_event_cache');
add_action('restore_post', 'rsvpmaker_invalidate_event_cache');

function rsvpmaker_add_event_payment( $vars ) {
	global $wpdb, $rsvp_options;
	
			$rsvp_id = intval($vars['rsvp_id']);

			$rsvp_post_id = intval($vars['rsvp_post_id']);

			$paid = $vars['amount'];

			$invoice_id = get_post_meta( $rsvp_post_id, '_open_invoice_' . $rsvp_id, true );

			$charge = get_post_meta( $rsvp_post_id, '_invoice_' . $rsvp_id, true );
			$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i  WHERE id=%d ",$wpdb->prefix . "rsvpmaker",$rsvp_id), ARRAY_A);
			$previous_paid = (float) $row['amountpaid'];
			$totalpaid = $previous_paid + $paid;
			$owed = $row['fee_total'] - $totalpaid;
			$vars['previous_paid'] = $previous_paid;
			$updatesql = $wpdb->prepare("UPDATE %i SET amountpaid=%s, owed=%s WHERE id=%d ",$wpdb->prefix . "rsvpmaker",$totalpaid,$owed,$rsvp_id);
			$wpdb->query( $updatesql );

			add_post_meta( $rsvp_post_id, '_paid_' . $rsvp_id, $vars['amount'] );

			$vars['payment_confirmation_message'] = '<p>';

			$message_id = get_post_meta( $rsvp_post_id, 'payment_confirmation_message', true );
			$vars['payment_confirmation_message'] = number_format($paid, 2) . ' '.__('paid', 'rsvpmaker');
			if($paid != $totalpaid)
				$vars['payment_confirmation_message'] .= ' (' . __('Total payments', 'rsvpmaker') . ': ' . number_format($totalpaid, 2) . ')';
			$vars['payment_confirmation_message'] .= ' ' . $rsvp_options['paypal_currency'] . '</p>';

			if ( $message_id ) {
				$message_post = get_post( $message_id );
				$vars['payment_confirmation_message'] .= rsvpmaker_email_html( $message_post->post_content );
			}

			delete_post_meta( $rsvp_post_id, '_open_invoice_' . $rsvp_id );

			delete_post_meta( $rsvp_post_id, '_invoice_' . $rsvp_id );

		$gift_certificate = '';
        if(!empty($vars['purchase_code'])) {
          $purchase = get_transient($vars['purchase_code']);
          if(!empty($purchase[2]))
            $details['rsvp_to'] = sanitize_text_field($purchase[2]);
          if(!empty($vars['is_gift_certificate'])) {
			$rsvptable = $wpdb->prefix.'rsvpmaker';
			$details = $wpdb->get_var($wpdb->prepare("SELECT details FROM %i WHERE id=",$rsvptable,$rsvp_id));
			$details = unserialize($details); 
            $gift_certificate = 'GIFT'.wp_generate_password(12, false, false);
            $vars['gift_certificate'] = $details['gift_certficate'] = $gift_certificate;
            $sql = $wpdb->prepare("UPDATE %i set details=%s WHERE id=%d",$rsvptable,serialize($details),$rsvp_id);
            $wpdb->query($sql);
            add_option($gift_certificate,trim(preg_replace('/[^0-9\.]/','',$purchase[1])));
          }
        }
	return $vars;
}