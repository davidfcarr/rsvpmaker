<?php

/*
RSVPMaker API Endpoints
*/

class RSVPMaker_Listing_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'future';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return true;

	}
	public function get_items( $request ) {
	global $rsvp_options;

		if ( ! empty( $rsvpmaker_options['api_key'] ) && ! empty( $_GET['key'] ) && $rsvpmaker_options['api_key'] != $_GET['key'] ) {
			return new WP_Error( 'unauthorized', 'Invalid API key', array( 'status' => 401 ) );
		}

		if ( ! empty( $_GET['nonce'] ) && ! wp_verify_nonce( sanitize_text_field($_GET['nonce']), 'rsvpmaker_api' ) ) {
			return new WP_Error( 'unauthorized', 'Invalid nonce', array( 'status' => 401 ) );
		}
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');

		$events = rsvpmaker_get_future_events(null,15);

		if ( empty( $events ) ) {

			$events = [];

		}
		foreach($events as $index => $post) {
			$events[$index]->permalink = get_permalink($post->ID);
			$events[$index]->neatdate = rsvpmaker_date( $rsvp_options['long_date'], $post->ts_start);
			$events[$index]->types = wp_get_post_terms($post->ID,'rsvpmaker-type',array('fields'=>'names'));
		}

		return new WP_REST_Response( $events, 200 );

	}

}

class RSVPMaker_Types_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'types';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return true;

	}

	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$types = get_terms( array('taxonomy' =>'rsvpmaker-type','hide_empty' => false) );

		return new WP_REST_Response( $types, 200 );

	}
	// other functions to override

	// create_item(), update_item(), delete_item() and get_item()
}
class RSVPMaker_Authors_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'authors';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return true;

	}
	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$authors = get_rsvpmaker_authors();
		return new WP_REST_Response( $authors, 200 );
	}
}
class RSVPMaker_By_Type_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'type/(?P<type>[A-Z0-9a-z_\-]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return true;

	}
	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$wp_query = rsvpmaker_upcoming_query(array('type'=>$request['type']));
		$posts    = $wp_query->get_posts();
		if ( empty( $posts ) ) {
			return new WP_Error( 'empty_category', 'there is no post in this category ' . $request['type'], array( 'status' => 404 ) );
		}
		foreach($posts as $index => $post) {
			$posts[$index]->permalink = get_permalink($post->ID);
		}
		return new WP_REST_Response( $posts, 200 );
	}
	// other functions to override

	// create_item(), update_item(), delete_item() and get_item()
}

class RSVPMaker_GuestList_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'guestlist/(?P<post_id>[0-9]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		global $rsvp_options;

		$meta = get_post_meta( $request['post_id'], '_rsvp_show_attendees', true );

		if ( $meta ) {

			return true;

		} elseif ( ( $meta == '' ) && $rsvp_options['show_attendees'] ) {

			return true; // if not explicitly set for event, default is positive value
		}

		return false;

	}
	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb;

		$event = $request['post_id'];
		$sql = $wpdb->prepare("SELECT first,last,note FROM %i WHERE event=%d AND yesno=1 ORDER BY id DESC",$wpdb->prefix . "rsvpmaker",$event);
		$attendees = $wpdb->get_results( $sql );

		return new WP_REST_Response( $attendees, 200 );

	}

}
class RSVPMaker_ClearDateCache extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'clearcache/(?P<post_id>[0-9]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return true;

	}
	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		delete_transient( 'rsvpmakerdates' );

		return new WP_REST_Response( (object) 'deleted rsvpmakerdates transient', 200 );

	}

}
class RSVPMaker_Sked_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'sked/(?P<post_id>[0-9]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return true;

	}
	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$sked = rsvpmaker_get_template_sked( intval($request['post_id']) );

		return new WP_REST_Response( $sked, 200 );

	}

}

class RSVPMaker_StripeSuccess_Controller extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'stripesuccess/(?P<txkey>.+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST,GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		$token = isset($_GET['nonce']) ? sanitize_text_field($_GET['nonce']) : '';
		$idempotency_key = $request->get_param( 'txkey' ); // Adjust 'id' to match your REST route parameter name
		$stored_token = get_transient( 'rsvpmaker_stripe_token_' . $idempotency_key );
		if ( empty( $token ) || empty( $stored_token ) ) {
			return false;
		}
		// Secure timing-safe string comparison
		$is_valid = hash_equals( $stored_token, $token );
		// Optional: Delete transient once validated to make it strictly single-use
		if ( $is_valid ) {
			delete_transient( 'rsvpmaker_stripe_token_' . $idempotency_key );
		}
    return $is_valid;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');

		global $wpdb, $rsvp_options;

		$base = get_option( sanitize_text_field($request['txkey']), true );

		$key = 'conf:' . time();

		foreach ( $_POST as $name => $value ) {
			$vars[ $name ] = sanitize_text_field( $value );
		}

		if ( is_array( $base ) ) {
			foreach ( $base as $name => $value ) {
				if ( empty( $vars[ $name ] ) ) {
					$vars[ $name ] = sanitize_text_field($value);
				}
			}
		}

		if ( ! empty( $vars['rsvp_id'] ) ) {

			$vars = rsvpmaker_add_event_payment( $vars );
		rsvpmaker_stripe_payment_log( $vars, $key );
		delete_option( $request['txkey'] );
        wp_schedule_single_event( time() + 30, 'rsvpmaker_after_payment',array('stripe'));
		return new WP_REST_Response( $vars, 200 );
	}
}
}

class RSVP_Export extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'import/(?P<code>.+)/(?P<start>.+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'handle' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {

		$code = get_option( 'rsvptm_export_lock' );

		if ( empty( $code ) ) {

			return $false;
		}

		$parts = explode( ':', $code );

		$t = (int) $parts[1];

		if ( $t < time() ) {

			return false;
		}

		return ( $code == $request['code'] );

	}
	public function handle( $request ) {

		global $wpdb;

		$start = $request['start'];

		$sql = $wpdb->prepare("SELECT * FROM %i WHERE ID > %d AND post_type='rsvpmaker' AND post_status='publish' ORDER BY ID LIMIT 0,50",$wpdb->posts,$start);

		$future = $wpdb->get_results( $sql );

		foreach ( $future as $index => $row ) {

			$sql = $wpdb->prepare("select * from %i WHERE post_id=%d", $wpdb->postmeta, $row->ID);

			$metaresults = $wpdb->get_results( $sql );

			foreach ( $metaresults as $metarow ) {

				$future[ $index ]->meta[] = $metarow;

			}
		}

		return new WP_REST_Response( $future, 200 );

	}

}
class RSVP_RunImport extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'importnow';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST',

					'callback'            => array( $this, 'handle' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		// nonce check here

		return (current_user_can( 'manage_options' )  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) );
	}

	public function handle( $request ) {

		global $wpdb;

		$error = '';

		$imported = 0;

		$top = 0;

		if ( isset( $_POST['importrsvp'] ) ) {

			$url  = sanitize_text_field( $_POST['importrsvp'] );
			$url .= '/' . (int) $_POST['start'];

			if ( rsvpmaker_is_url_local( $url ) ) {

				$error = 'You cannot import into the same site you are exporting from';

			} else {

				$remote = wp_remote_get( $url );

				if ( is_wp_error( $remote ) ) {

					$error = $remote->get_error_message();

				} else {

					$remote_events = $remote['body'];

					if ( strpos( $remote_events, 'rest_forbidden' ) ) {

						$error = 'forbidden';
					}
				}
			}

			if ( empty( $error ) ) {

				$events = json_decode( $remote_events );

				if ( ! empty( $events ) ) {

					foreach ( $events as $event ) {

						  $top = $event->ID;

						  $newpost['post_title'] = $event->post_title;

						  $newpost['post_content'] = $event->post_content;

						  $newpost['post_status'] = 'publish';

						  $newpost['post_type'] = 'rsvpmaker';

						  $post_id = wp_insert_post( $newpost );

						if ( $post_id ) {

							$imported++;

							if ( ! empty( $event->meta ) ) {

								foreach ( $event->meta as $metarow ) {

									  $sql = $wpdb->prepare( "INSERT INTO %i SET post_id=%s, meta_key=%s, meta_value=%s", $wpdb->postmeta, $post_id, $metarow->meta_key, $metarow->meta_value );

									  $wpdb->query( $sql );

								}
							}//meta array

						}//post_id

					}//end for event loop
				}
			} //end empty error
		}//end post value

		return new WP_REST_Response(
			array(
				'error'    => $error,
				'imported' => $imported,
				'top'      => $top,
			),
			200
		);

	}//end handle()

}//end class
class RSVPMaker_Email_Lookup extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'email_lookup/(?P<nonce>.+)/(?P<event>[0-9]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return wp_verify_nonce( $request['nonce'], 'rsvp_email_lookup' );

	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');

		global $wpdb;

		$event = $request['event'];

		$email = sanitize_email( $_GET['email_search'] );
		$send_requested = ! empty( $_GET['send_lookup_mail'] );

		$output = ajax_rsvp_email_lookup( $email, $event, $send_requested );

		return new WP_REST_Response( $output, 200 );

	}

}
class RSVPMaker_RSVP_Submit extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'rsvp_submit';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
				),
			)
		);
	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
		$postdata = wp_unslash( $_POST );
		if ( empty( $postdata ) ) {
			$postdata = $request->get_params();
		}
		if ( empty( $postdata['profile'] ) || empty( $postdata['event'] ) ) {
			return new WP_Error( 'rsvp_submit_missing', esc_html__( 'Missing RSVP submission data.', 'rsvpmaker' ), array( 'status' => 400 ) );
		}

		ob_start();
		$result = save_rsvp( $postdata, false, true );
		$buffered_output = trim( ob_get_clean() );
		if ( $buffered_output ) {
			error_log( 'RSVPMaker REST RSVP buffered output: ' . wp_strip_all_tags( $buffered_output ) );
		}
		if ( ! is_array( $result ) || empty( $result['success'] ) ) {
			$message = is_array( $result ) && ! empty( $result['error'] ) ? $result['error'] : esc_html__( 'Unable to save RSVP.', 'rsvpmaker' );
			return new WP_Error( 'rsvp_submit_failed', $message, array( 'status' => 400 ) );
		}

		$event_id = (int) $result['event_id'];
		$rsvp_id = (int) $result['rsvp_id'];
		$email = sanitize_email( $result['email'] );
		$permalink = get_permalink( $event_id );
		$update_link = add_query_arg(
			array(
				'e'      => $email,
				'update' => $rsvp_id,
				't'      => time(),
				'k'      => rsvpmaker_update_key( $rsvp_id, $event_id ),
			),
			$permalink
		) . '#rsvpnow';

		return new WP_REST_Response(
			array(
				'success'           => true,
				'rsvp_id'           => $rsvp_id,
				'event_id'          => $event_id,
				'email'             => $email,
				'state_url'         => $result['redirect_url'],
				'update_link'       => $update_link,
				'confirmation_html' => rsvpmaker_registration_saved_html( $event_id, $rsvp_id, $email ),
			),
			200
		);
	}
}
class RSVPMaker_Signed_Up extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'signed_up';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {

		return wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION );

	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');

		global $wpdb;

		$event = (int) $_GET['event'];

		$output = rsvpmaker_signed_up_ajax( $event );

		return new WP_REST_Response( $output, 200 );

	}

}

class RSVPMaker_Shared_Template extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';

		$path = 'shared_template/(?P<post_id>[0-9]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}
	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$post_id  = $request['post_id'];
		$template = get_post( $post_id );
		$shared   = get_post_meta( $post_id, 'rsvpmaker_shared_template', true );
		if ( empty( $template ) || empty( $shared ) ) {
			return new WP_REST_Response( false, 200 );
		}
		$export['post_title']   = $template->post_title;
		$export['post_content'] = $template->post_content;
		return new WP_REST_Response( $export, 200 );
	}
}

class RSVPMaker_Setup extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'setup';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return (current_user_can( 'edit_rsvpmakers' ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) );
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$editurl = rsvpmaker_setup_post( true );
		return new WP_REST_Response( $editurl, 200 );
	}
}

class RSVPMaker_Email_Templates extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'email_templates';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return (current_user_can( 'edit_others_rsvpemails' ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) );
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$templates = $_POST['rsvpmaker_email_template']; // array
		$output    = '<h2>' . esc_html__( 'Updated', 'rsvpmaker' ) . '</h2>';
		foreach ( $templates as $index => $template ) {
			$template['html']    = wp_kses_post(stripslashes( $template['html']) );
			$templates[ $index ] = $template;
			$output             .= sprintf( '<p><a target="_blank" href="%s">Preview %s</a></p>', admin_url( '?preview_broadcast_in_template=' . $index ), $template['slug'] );
		}
		update_option( 'rsvpmaker_email_template', $templates );
		$output .= sprintf( '<p><a href="%s">%s</a></p>', admin_url( 'edit.php?post_type=rsvpemail&page=rsvpmaker_email_template' ), esc_html__( 'Edit', 'rsvpmaker' ) );
		return new WP_REST_Response( $output, 200 );
	}
}

class RSVPMaker_Notification_Templates extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'notification_templates';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return (current_user_can( 'edit_others_rsvpemails' ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) );
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$output = '<h2>' . esc_html__( 'Updated', 'rsvpmaker' ) . '</h2>';
		if ( isset( $_POST['ntemp'] ) ) {
			$ntemp = $_POST['ntemp'];
			foreach($ntemp as $index => $data) {
				$ntemp[$index]['subject'] = sanitize_text_field($ntemp[$index]['subject']);
				$ntemp[$index]['body'] = wp_kses_post($ntemp[$index]['body']);
			}
			if ( ! empty( $_POST['newtemplate']['subject'] ) && ! empty( $_POST['newtemplate_label'] ) ) {
				$index = sanitize_text_field($_POST['newtemplate_label']);
				$ntemp[ $index ]['subject'] = sanitize_text_field( $_POST['newtemplate']['subject'] );
				$ntemp[ $index ]['body']    = wp_kses_post( $_POST['newtemplate']['body'] );
			}
			update_option( 'rsvpmaker_notification_templates', stripslashes_deep( $ntemp ) );
		}
		$output .= sprintf( '<p><a href="%s">%s</a></p>', admin_url( 'edit.php?post_type=rsvpemail&page=rsvpmaker_notification_templates' ), esc_html__( 'Edit', 'rsvpmaker' ) );
		return new WP_REST_Response( $output, 200 );
	}
}

class RSVPMaker_Details extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvpmaker_details';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return (current_user_can( 'edit_rsvpmakers' ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) );
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$output = rsvpmaker_details_post();
		return new WP_REST_Response( $output, 200 );
	}
}

class RSVPMaker_Time_And_Zone extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'time_and_zone/(?P<post_id>[0-9a-z]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$date = '';
		if ( $request['post_id'] == 'nextrsvp' ) {
			$event = get_next_rsvp_on();
			if ( $event ) {
				$date = $event->datetime;
			}
		} elseif ( $request['post_id'] == 'next' ) {
			$event = get_next_rsvpmaker();
			if ( $event ) {
				$date = $event->datetime;
			}
		} elseif ( is_numeric( $request['post_id'] ) ) {
			$date = get_rsvp_date( $request['post_id'] );
		}

		if ( ! empty( $date ) ) {
			$t = rsvpmaker_strtotime( $date ) * 1000;
		}
		return new WP_REST_Response( $t, 200 );
	}
}

class RSVPMaker_Events_with_Timezone extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'events_with_timezone';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $default_tz;
		$last_tz = '';
		$events  = array();
		$list    = rsvpmaker_get_future_events( array( 'limit' => 10 ) );
		if ( $list ) {
			foreach ( $list as $event ) {
				$timezone = rsvpmaker_get_timezone_string( $event->ID );
				if ( $timezone != $last_tz ) {
					date_default_timezone_set( $timezone );
					$last_tz = $timezone;
				}
				$t        = strtotime( $event->datetime );
				$end      = strtotime( $event->enddate );
				$events[] = array(
					'ts'              => $t,
					'end'             => $end,
					'timezone_string' => $timezone,
					'site'            => get_option( 'blogname' ),
					'post_title'      => $event->post_title,
					'permalink'       => get_permalink( $event->ID ),
				);
			}
		}
		return new WP_REST_Response( $events, 200 );
	}
}

class RSVPMaker_Flux_Capacitor extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'flux_capacitor';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'POST',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $default_tz, $rsvp_options, $post;
		$post_id = intval($_POST['post_id']);
		if ( empty( $post_id ) ) {
			return new WP_REST_Response( array( 'error' => 'Missing post_id' ), 400 );
		}
		$post   = get_post( $post_id );
		$event = get_rsvpmaker_event( $post_id );
		$time   = $event->ts_start;
		$originaltime = $event->date;
		$end    = $event->ts_end;
		$tz     = sanitize_text_field( $_POST['tzstring'] );
		$format = sanitize_text_field( $_POST['format'] );
		$timezone_abbrev = sanitize_text_field($_POST['timezone_abbrev']);
		$event_id = $post_id;
	
		$s3 = rsvpmaker_date( 'T', $time );
		$times['post_id'] = $post_id;
		$times['original_time'] = $originaltime;
		$times['event'] = $event;
		$times['new_time'] = rsvpmaker_date('Y-m-d H:i:s',$time,$tz);
		$times['original_time'] = $originaltime;
		if($times['new_time'] == $times['original_time'])
			$times['content'] = '';
		else {
			// strip off year
			$rsvp_options['long_date'] = str_replace( ', %Y', '', $rsvp_options['long_date'] );
			$times['content']          = '<span class="rsvpmaker-alternative-time"><em>';
			if ( $format == 'time' ) {
				$times['content'] .= rsvpmaker_date( $rsvp_options['time_format'], $time, $tz );
				if ( $end ) {
					$times['content'] .= ' to ' . rsvpmaker_date( 'g:i A T', $end, $tz );
				}
			} else {
				$times['content'] .= $day1 = rsvpmaker_date( $rsvp_options['long_date'], $time, $tz );
				$times['content'] .= ' ' . rsvpmaker_date( 'g:i A T', $time, $tz );
				if ( !empty($event->display_type) ) {
					$times['content'] .= ' to ';
					$day2              = rsvpmaker_date( $rsvp_options['long_date'], $end, $tz );
					if ( $day2 != $day1 ) {
						$times['content'] .= $day2 . ' ';
					}
					$times['content'] .= rsvpmaker_date( 'g:i A T', $end, $tz );
				}
			}
			$times['content']          .= '</em></span>';
		}
		$choices = wp_timezone_choice( $tz );
		$label = esc_html__( 'Manual Offsets' );
		$parts   = explode( '<optgroup label="'.$label, $choices );
		$times['tzoptions'] = $parts[0];
		return new WP_REST_Response( $times, 200 );
	}
}

add_shortcode('tz_string_test', function() {
	return '<pre>'.htmlentities(wp_timezone_choice( wp_timezone_string() )).'</pre>';
});

class RSVPMaker_Daily extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'daily/(?P<event>[0-9a-z]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb;
		$sql = $wpdb->prepare("SELECT * FROM ".$wpdb->prefix."rsvpmaker WHERE event=%d ORDER BY timestamp",$request['event']);
		$results = $wpdb->get_results($sql);
		$daily_count = [];
		$count = 0;
		$wasdate = '';
		$count = 0;
		foreach($results as $row) {
			$date = rsvpmaker_date('Y-m-d',rsvpmaker_strtotime($row->timestamp));
			if(isset($daily_count[$date]))
			$daily_count[$date]++;
			else
			$daily_count[$date] = 1;
		}
		$return_array = [];
		foreach($daily_count as $date => $count) {
			$return_array[] = array('date' => $date, 'count' => $count);
		}
		return new WP_REST_Response( $return_array, 200 );
	}
}

class RSVPMaker_Preview extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'preview/(?P<block>.+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		// Check if the current user has permission to edit posts
    if ( ! current_user_can( 'edit_posts' ) ) {
        return new WP_Error(
            'rest_forbidden',
            esc_html__( 'You do not have permission to preview this block.', 'rsvpmaker' ),
            array( 'status' => rest_authorization_required_code() )
        );
    }
		return true;
	}

	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$attributes = $_GET;
		$attributes['server'] = true;

		if('one' == $request['block'])
			return new WP_REST_Response( rsvpmaker_one($attributes), 200 );
		if('do_blocks' == $request['block']) {
			global $post;
			$post = get_post($attributes['post_id']);
			$blocks = (!empty($post->post_content)) ? do_blocks($post->post_content) : '';
			return new WP_REST_Response( $blocks, 200 );
		}
		if('eventslisting' == $request['block'])
			return new WP_REST_Response( rsvpmaker_event_listing($attributes), 200 );
		if('next-events' == $request['block'])
			return new WP_REST_Response( rsvpmaker_next_rsvps($attributes), 200 );
		if('schedule' == $request['block'])
			return new WP_REST_Response( rsvpmaker_daily_schedule($attributes), 200 );
		if('future-rsvp-links' == $request['block']) {
			return new WP_REST_Response( future_rsvp_links($attributes), 200 );
		}
		if('emailpostorposts' == $request['block'])
			return new WP_REST_Response( rsvpmaker_emailpostorposts($attributes), 200 );
	}
}

class RSVPMaker_PorC extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'postsorcategories';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => 'GET',

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
		rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$pc[] = array('label' => 'Choose Post or Category', 'value' => '');
		$posts = get_posts('posts_per_page=20');
		foreach($posts as $p)
			$pc[] = array('label' => $p->post_title, 'value' => $p->ID);
		$categories = get_categories();
		foreach($categories as $category)
			$pc[] = array('label' => 'Category: '.$category->name, 'value' => $category->slug);
		return new WP_REST_Response($pc, 200 );
	}
}

class RSVPMaker_Confirmation_Code extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvpmaker_confirmation/(?P<code>.+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$transient = get_transient('remote_nonce');
		$result = (empty($transient)) ? false : $request['code'] == $transient;
		return new WP_REST_Response( $result, 200 );
	}
}

class PostmarkIncoming extends WP_REST_Controller {

	public function register_routes() {
	  $namespace = 'rsvpmaker/v1';
	  $path = 'postmark_incoming/(?P<code>.+)';

	  register_rest_route( $namespace, '/' . $path, [
		array(
		  'methods'             => array('GET','POST','PUT','PATCH','DELETE'),
		  'callback'            => array( $this, 'get_items' ),
		  'permission_callback' => array( $this, 'get_items_permissions_check' )
			  ),
		  ]);     
	  }

	public function get_items_permissions_check($request) {
		$postmark = get_rsvpmaker_postmark_options();
		return (!empty($postmark['handle_incoming']) && $request['code'] == $postmark['handle_incoming']);
	}

	public function get_items($request) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	$opbusiness = false;
	$json = file_get_contents('php://input');
	$data = json_decode(trim($json));

	if(empty($data) || !is_object($data)) {
		return new WP_REST_Response(array('ok' => false, 'error' => 'invalid_json'), 400);
	}

	if(empty($data->ToFull) || !is_array($data->ToFull))
		$data->ToFull = array();
	if(empty($data->CcFull) || !is_array($data->CcFull))
		$data->CcFull = array();

	// Fallback for payloads that include only To/Cc strings.
	if(empty($data->ToFull) && !empty($data->To)) {
		$to_emails = wp_parse_list($data->To);
		foreach($to_emails as $to_email) {
			$to_email = sanitize_email($to_email);
			if(!empty($to_email))
				$data->ToFull[] = (object) array('Email' => $to_email);
		}
	}
	if(empty($data->CcFull) && !empty($data->Cc)) {
		$cc_emails = wp_parse_list($data->Cc);
		foreach($cc_emails as $cc_email) {
			$cc_email = sanitize_email($cc_email);
			if(!empty($cc_email))
				$data->CcFull[] = (object) array('Email' => $cc_email);
		}
	}

	$tolist = $cclist = $audience = array();
	foreach($data->ToFull as $tf) {
		if(empty($tf->Email))
			continue;
		$email = strtolower(trim($tf->Email));
		$audience[] = $email;
		$tolist[] = $email;
		if((strpos($email,'p@') !== false) || (strpos($email,'p-') !== false))
			$opbusiness = true;
	}
	foreach($data->CcFull as $cf) {
		if(empty($cf->Email))
			continue;
		$email = strtolower(trim($cf->Email));
		$audience[] = $email;
		$cclist[] = $email;
	}

	$audience = array_values(array_unique(array_filter($audience)));
	if(empty($audience)) {
		return new WP_REST_Response(array('ok' => false, 'error' => 'no_recipients'), 422);
	}

	//todo more flexible blacklist system
	$blacklist = ['tmtpres@gmail.com'];
	$from_email = !empty($data->From) ? strtolower(trim($data->From)) : '';
	if(in_array($from_email,$blacklist,true)) {
		return new WP_REST_Response(array('ok' => true, 'blocked' => true), 200);
	}

	if(empty($data->Subject))
		$data->Subject = '(no subject)';
	if(empty($data->TextBody))
		$data->TextBody = '';

	$origin = sprintf("<p>Forwarded message, originally <br />From <a href=\"mailto:%s\">%s</a><br />To: %s<br />Cc: %s<br /><a href=\"mailto:%s?cc=%s&subject=Re: %s\">Reply All</a></p>",esc_attr($from_email), esc_html($from_email),htmlentities((string) $data->To),htmlentities((string) $data->Cc),esc_attr($from_email),implode(',',$audience),rawurlencode((string) $data->Subject));
	$origin .= '<div class="postmark-origin" style="padding:10px; background-color:#efefef">'.$origin.'</div>';
	$check = implode('|',$audience).$data->Subject;
	$last = get_transient('postmark_last_incoming');
	if($check == $last) {
		//rsvpmaker_debug_log($check,'incoming duplicate');
		return new WP_REST_Response(array('ok' => true, 'duplicate' => true), 200);
	}
	set_transient('postmark_last_incoming',$check,30);
	if(empty($data->HtmlBody))
		$data->HtmlBody = '<html><body>'.nl2br($data->TextBody).$origin.'</body></html>';
	else
		$data->HtmlBody = (strpos($data->HtmlBody,'</body>')) ? str_replace('</body>',$origin.'</body>',$data->HtmlBody) : $data->HtmlBody.$origin;

	$qpost = array();
	$head = '';
	$mail['subject'] = $qpost['post_title'] = $data->Subject;
	$mail['html'] = $qpost['post_content'] = $data->HtmlBody;
	if(strpos($qpost['post_content'],'</head>'))
	{
		$parts = explode('</head>',$qpost['post_content']);
		$qpost['post_content'] = "<html>".$parts[1];
		$head = $parts[0].'</head>';
	}

	$qpost['post_status'] = 'rsvpmessage';
	$qpost['post_type'] = 'rsvpemail';
	$post_id = wp_insert_post($qpost);
	$data->post_id = $post_id;
	if(!empty($head))
		add_post_meta($post_id,'_rsvpmail_head',$head);
	add_post_meta($post_id,'rsvprelay_from',$data->From);
	add_post_meta($post_id,'rsvprelay_fromname',$data->FromName);
	add_post_meta($post_id,'rsvprelay_postmark_to',$data->ToFull);
	add_post_meta($post_id,'rsvprelay_postmark_cc',$data->CcFull);
	add_post_meta($post_id,'rsvprelay_postmark_audience',$audience);
	add_post_meta($post_id,'rsvprelay_postmark_data',$data);

	try {
		rsvpmaker_postmark_incoming($audience,$data,$post_id);
		do_action('postmark_incoming_email_object',$data,$json);
	}
	catch(Throwable $e) {
		error_log('postmark incoming relay error '.$e->getMessage());
		return new WP_REST_Response(array('ok' => false, 'error' => 'relay_failure', 'message' => $e->getMessage()), 500);
	}

	return new WP_REST_Response($data, 200);
	}
}

class RSVPMaker_Confirm_Email_Membership extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvpmailer_member/(?P<email>.+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb;
		//patchstack fix, filter out anything other than email
		$email = rsvpmail_contains_email($request['email']);
		if($email)
		{
			$table = rsvpmaker_guest_list_table();
			$sql = $wpdb->prepare("select id from %i where LOWER(email) = LOWER(%s)",$table,$email) ;
			$result = ($wpdb->get_var($sql) > 0);
		}
		else
			$result = false;
		return new WP_REST_Response( $result, 200 );
	}
}

class RSVPMail_Remote_Signup extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvpmailer_signup/(?P<code>.+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
		$valid = (isset($_POST['em']) && empty($_POST['extra_special_discount_code']) && (urldecode($request['code']) == get_rsvpmail_signup_key()));
		if(!$valid)
			rsvpmaker_debug_log($_POST,'spam signup');
		return $valid;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb;
		$email = '';
		if(isset($_POST['em']))
			$email = trim($_POST['em']);
		elseif(isset($_POST['email']))
			$email = trim($_POST['email']);

		$origin = get_http_origin();

		if(!strpos($origin,$_SERVER['SERVER_NAME'])) //(check_ajax_referer('rsvp_mailing_list','rsvp_mailing_list', false))
			{
				$result['message'] = 'Security check failed '.$origin;
			}
		elseif(!empty($_POST['extra_special_discount_code']))
			$result['message'] = 'Something went wrong, sorry';
		elseif(is_email($email))
		{   
			$first = isset($_POST['first']) ? sanitize_text_field($_POST['first']) : '';
			$last = isset($_POST['last']) ? sanitize_text_field($_POST['last']) : '';
			$result['message'] = strip_tags(rsvpmaker_guest_list_add($email,$first,$last,'',0));
			$result['success'] = true;
			$result['code'] = urldecode($request['code']);
			$result['key'] = get_rsvpmail_signup_key();
		}
		else {
			$result['message'] = 'Please enter a valid email address. You entered: '.$email;
			$result['success'] = false;
		}
		$result['postwas'] = $_POST;
		add_post_meta(1,'rsvpmail_signup',var_export($_POST,true)."\n\n".var_export($_SERVER,true)."\n\n".var_export($result,true));
		return new WP_REST_Response( $result, 200 );
	}
}

class RSVPMaker_Flex_Form extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'flexform';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		global $rsvp_options;
		
		$post_id = intval($_POST['post_id']);
		$valid = (empty($_POST['extra_special_discount_code']) && $post_id);
		if($valid && get_post_meta($post_id,'flexform_recaptcha',true) )
			$valid = rsvpmaker_recaptcha_check ($rsvp_options["rsvp_recaptcha_site_key"],$rsvp_options["rsvp_recaptcha_secret"]);
		return $valid;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb;
		ob_start();
		$rsvpformvars = array_map('sanitize_textarea_field',$_POST['profile']);
		$slug = sanitize_text_field($_POST['appslug']);
		if('contact' == $slug)
			$result = rsvpmaker_contact_form($rsvpformvars);
		else {
			$result = apply_filters('rsvpflexform_'.$slug,array('message' => 'Error: unrecognized app, '.$slug),$rsvpformvars);
		}
		$result['message'] .= trim(strip_tags(ob_get_clean()));
		return new WP_REST_Response( $result, 200 );
	}
}
class RSVPMaker_Form extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvp_form';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $rsvp_options, $post, $current_user;
		$json = file_get_contents('php://input');
		$updated = array();
		$post_id = (empty($_GET['post_id']) || !is_numeric($_GET['post_id'])) ? 0 : intval($_GET['post_id']);
		$template_id = ($post_id) ? get_post_meta($post_id,'_meet_recur',true) : 0;
		$post = ($post_id) ? get_post($post_id) : null;
		$reusable = get_option('rsvpmaker_forms', array());
		if(isset($_GET['contact']) && 'undefined' != $_GET['contact']) {
			if(!in_array('Form:Contact',$reusable))
			{
				$updated['post_title'] = 'Form:Contact';
				$updated['post_type'] = 'rsvpmaker_form';
				$updated['post_author'] = $current_user->ID;
				$updated['post_content'] = '<!-- wp:rsvpmaker/formfield {"label":"First Name","slug":"first","guestform":true,"sluglocked":true,"required":"required"} /-->

<!-- wp:rsvpmaker/formfield {"label":"Last Name","slug":"last","guestform":true,"sluglocked":true,"required":"required"} /-->

<!-- wp:rsvpmaker/formfield {"label":"Email","slug":"email","sluglocked":true,"required":"required","fieldType":"email"} /-->

<!-- wp:rsvpmaker/formfield {"label":"Phone","slug":"phone","fieldType":"tel"} /-->

<!-- wp:rsvpmaker/formselect {"label":"Phone Type","slug":"phone_type","choicearray":["Mobile Phone","Home Phone","Work Phone"]} /-->

<!-- wp:rsvpmaker/formnote /-->';
				$updated['post_status'] = 'publish';
				$form_id = wp_insert_post($updated);
				$reusable[$form_id] = 'Form:Contact';
				update_option('rsvpmaker_forms',$reusable);
		}
	}
		if(!empty($_GET['form_id'])) {
			if((strpos($_GET['form_id'],'clone') !== false) && (current_user_can('manage_options') || current_user_can('edit_post',$post_id)))
			{
				$reusable_name = '';
				$form_id = $_GET['form_id'];
				if(strpos($form_id,'|'))
				{
					$parts = explode('|',$form_id);
					$form_id = $parts[0];
					$reusable_name = sanitize_text_field($parts[1]);
				}
				$form_id = intval(str_replace('clone','',$form_id));
				$form = get_post($form_id);
				if($form) {
					$response['copied'] = $form->post_title;
					if($reusable_name)
						$title = 'Form:'.$reusable_name;
					elseif($post_id)
						$title = 'Form for Post '.$post_id;
					else {
						$reusable_name = date('r');
						$title = 'Form:'.$reusable_name;
					}
					$updated['post_title'] = $title;
					$updated['post_type'] = 'rsvpmaker_form';
					$updated['post_author'] = $current_user->ID;
					$updated['post_content'] = $form->post_content;
					$updated['post_status'] = 'publish';
					$updated['post_parent'] = $post_id;
					$form_id = wp_insert_post($updated);
					$updated['ID'] = $form_id;
					$form = (object) $updated;
					update_post_meta($post_id,'_rsvp_form',$form_id);
					$response['form_changed'] = $form_id;
					if($reusable_name) {
						$reusable[$form_id] = $updated['post_title'];
						update_option('rsvpmaker_forms',$reusable);
					}
				}
			}
			else {
				$form_id = intval($_GET['form_id']);
				if($post_id && current_user_can('edit_post',$post_id))
					update_post_meta($post_id,'_rsvp_form',$form_id);	
			}
		}
		elseif($post_id) {
			$form_id = get_post_meta($post_id,'_rsvp_form',true);
			$response['form_id_from_meta'] = $form_id;
		}
		if(empty($form_id)) {
			if(isset($_GET['contact']) && 'undefined' != $_GET['contact']) {
				$form_id = array_search('Form:Contact',$reusable);
			}
			else
				$form_id = $rsvp_options['rsvp_form'];
		}
		if(!empty($json)) {
			if($post_id)
			{
				if(!current_user_can('edit_post',$post_id))
				return new WP_REST_Response( array('status' => 'User does not have rights to edit this document'), 401 );
			}
			else {
				if(!current_user_can('edit_post',$form_id))
				return new WP_REST_Response( array('status' => 'User lacks administrative rights'), 401 );
			}
			$data = json_decode(trim($json));
			if(!empty($data->start) && $post_id)
				update_post_meta($post_id,'_rsvp_start',rsvpmaker_strtotime($data->start));
			if(!empty($data->deadline) && $post_id)
				update_post_meta($post_id,'_rsvp_start',rsvpmaker_strtotime($data->deadline));
			if(isset($data->form) && is_array($data->form)) {
				$output = '';
				foreach($data->form as $index => $block) {
					if($block->blockName)
						$output .= rsvpBlockDataOutput($block, $post_id);
				}
				if($data->newForm) {
						$updated['post_title'] = 'Form:'.$data->newForm;
						$updated['post_type'] = 'rsvpmaker_form';
						$updated['post_author'] = $current_user->ID;
						$updated['post_content'] = $output;
						$updated['post_status'] = 'publish';
						$form_id = wp_insert_post($updated);
						if($data->event_id)
							update_post_meta($data->event_id,'_rsvp_form',$form_id);
						$reusable = get_option('rsvpmaker_forms', array());
						$reusable[$form_id] = $updated['post_title'];
						$response['form_changed'] = $form_id;
						update_option('rsvpmaker_forms',$reusable);
				}
				else {
					$updated['ID'] = $form_id;
					$updated['post_content'] = $output;
					$upid = wp_update_post($updated);	
				}	
			}
		}
		$form = get_post($form_id);
		if(empty($form) || !strpos($form->post_content,'rsvpmaker/formfield')) {
			$form_id = upgrade_rsvpform(false,$form_id); // missing or corrupted form
			$form = get_post($form_id);
			$response['attempted_reset'] = true;
		}

		$response['form_id'] = $form_id;
		$response['post_status'] = $form->post_status;
		$response['form_title'] = $form->post_title;
		$response['form_parent'] = ($form->post_parent) ? $form->post_parent : 0;
		$response['default_form'] = $rsvp_options['rsvp_form'];
		$custom_form = ($post_id && ($post_id == $form->post_parent));
		$event_template = ($post_id) ? get_post_meta($post_id,'_rsvp_recur',true) : 0;
		$template_form = ($event_template) ? intval(get_post_meta($event_template,'_rsvp_form',true)) : 0;
		$response['default_form'] = $rsvp_options['rsvp_form'];
		$response['is_default'] = ($form_id == $rsvp_options['rsvp_form']);
		$response['is_inherited'] = ($form_id == $template_form);
		$response['form'] = parse_blocks($form->post_content);
		$response['rendered_form'] = do_blocks($form->post_content);
		if(isset($_GET['contact']) && 'undefined' != $_GET['contact']) {
			$contact_attributes = array(
				'form_id' => $form_id,
				'order' => empty($_GET['order']) ? '' : sanitize_text_field(wp_unslash($_GET['order'])),
				'gateway' => empty($_GET['gateway']) ? 'Default' : sanitize_text_field(wp_unslash($_GET['gateway'])),
				'gift' => empty($_GET['gift']) ? '0' : sanitize_text_field(wp_unslash($_GET['gift'])),
				'subject_label' => empty($_GET['subject_label']) ? esc_html__('Subject','rsvpmaker') : sanitize_text_field(wp_unslash($_GET['subject_label'])),
				'preview' => true,
			);
			ob_start();
			rsvpmaker_contact_form_output($contact_attributes);
			$response['contact_form_rendered'] = ob_get_clean();
		}
		$response['form_options'][] = array('value'=>'','label'=>__('Select/Edit Form','rsvpmaker'));

		if($custom_form)
			$response['form_options'][] = array('value'=>$form_id,'label'=>__('Custom Form for This Event','rsvpmaker'));
		$includedform = array($rsvp_options['rsvp_form']);
		if($template_form)
		{
			$response['form_options'][] = array('value'=>$template_form,'label'=>__('Edit Form for Event Template','rsvpmaker'));
			if($post_id)
				$response['form_options'][] = array('value'=>'clone'.$template_form,'label'=>__('Clone Form for Event Template','rsvpmaker'));
			$includedform[] = $template_form;
		}
		$response['form_options'][] = array('value'=>$rsvp_options['rsvp_form'],'label'=>__('Edit Default Form','rsvpmaker'));
		$response['form_options'][] = array('value'=>'clone'.$rsvp_options['rsvp_form'],'label'=>__('Clone Default Form','rsvpmaker'));
		if(empty($reusable))
			$reusable = get_option('rsvpmaker_forms');
		$response['reusable'] = $reusable;
		if(is_array($reusable)) {
			$reusable_filtered = array();
			foreach($reusable as $value => $label) {
				if('publish' == get_post_status($value)) {
					$reusable_filtered[$value] = $label;
				if(!in_array($value,$includedform)) {
					$label = str_replace('Form:','',$label);
					$response['form_options'][] = array('value'=>$value,'label'=>'Edit '.$label);
					$response['form_options'][] = array('value'=>'clone'.$value,'label'=>'Clone '.$label);
					if($value == $form_id)
						$response['is_reusable'] = 'Reusable Form: '.$label;
				}
				$includedform[] = $value;
				}

			}
			if(sizeof($reusable) != sizeof($reusable_filtered))
				update_option('rsvpmaker_forms',$reusable_filtered);
		}
		$allforms = $wpdb->get_results("SELECT ID, post_title FROM ".$wpdb->prefix."posts WHERE post_type='rsvpmaker_form' AND post_status='publish' ORDER BY ID DESC LIMIT 0,50");
		foreach($allforms as $f) {
			if(empty($reusable[$f->ID]) && !strpos($f->post_title,'button template')) {
				$response['form_options'][] = array('value'=>$f->ID,'label'=>'Edit '.$f->post_title);
				$response['form_options'][] = array('value'=>'clone'.$f->ID,'label'=>'Clone '.$f->post_title);
				if($f->ID == $form_id) {
					$reusable[$form_id] = $f->post_title;
					update_option('rsvpmaker_forms',$reusable);
				}
			}
		}

		if($response['is_default'])
			$response['current_form'] = 'Default';
		elseif($response['is_inherited'])
			$response['current_form'] = 'Inherited from Template';
		elseif(!empty($response['is_reusable']))
			$response['current_form'] = $response['is_reusable'];
		else
			$response['current_form'] = $form->post_title;
		$response['tweaked'] = 'test';
		$response['updated'] = $updated;
		return new WP_REST_Response( $response, 200 );
	}
}

class RSVP_Options_Json extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvp_options';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return current_user_can('manage_options');
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $rsvp_options, $current_user;
		$json = file_get_contents('php://input');
		$actions = [];
		$changes = 0;
		$status = [];
		$mergeresult = array();
		if(!empty($json)) {
			$data = json_decode(trim($json));
			if(is_array($data)) {
				foreach($data as $o) {
					if(isset($o->type)) {
						if('option' == $o->type) {
							update_option($o->key,sanitize_rsvpopt($o->value));
						}
						elseif('option_raw' == $o->type) {
							$key = sanitize_key($o->key);
							if('rsvpmaker_discussion_active' == $key) {
								$active = intval($o->value);
								update_option($key, $active);
								if($active) {
									if(function_exists('deactivate_plugins')) {
										deactivate_plugins('wp-mailster/wp-mailster.php', false, false);
									}
									if(!wp_get_schedule('rsvpmaker_relay_init_hook') && !rsvpmaker_postmark_is_live()) {
										wp_schedule_event( strtotime('+2 minutes'), 'doubleminute', 'rsvpmaker_relay_init_hook' );
									}
								}
								else {
									wp_unschedule_hook('rsvpmaker_relay_init_hook');
								}
							}
							elseif('rsvpmaker_email_queue_limit' == $key) {
								update_option($key, intval($o->value));
							}
							else {
								update_option($key, sanitize_rsvpopt($o->value));
							}
						}
						elseif('meta' == $o->type)
						{
							update_post_meta($o->post_id,$o->key,sanitize_rsvpopt($o->value));
						}
						elseif('email_cap_update' == $o->type)
						{
							$role_updates = (array) $o->value;
							foreach($role_updates as $role_slug => $level) {
								$role_slug = sanitize_key($role_slug);
								$level = sanitize_key($level);
								if(empty($role_slug) || !get_role($role_slug) || ('administrator' == $role_slug)) {
									continue;
								}
								if(function_exists('remove_rsvpemail_caps_role')) {
									remove_rsvpemail_caps_role($role_slug);
								}
								if('edit' == $level && function_exists('add_rsvpemail_caps_role')) {
									add_rsvpemail_caps_role($role_slug, false);
								}
								elseif('publish' == $level && function_exists('add_rsvpemail_caps_role')) {
									add_rsvpemail_caps_role($role_slug, true);
								}
							}
						}
						elseif('action' == $o->type)
						{
							$actions[] = $o;//process these at the end
						}
						elseif('rsvp_options' == $o->type)
						{
							$status[] = "rsvp option change $o->key"; // $o->value
							$rsvp_options[$o->key] = sanitize_rsvpopt($o->value);
							$changes++;
						}
						elseif('mergearray' == $o->type)
						{
							$p = get_option($o->key, array());
							if(empty($p) && (strpos($o->key,'stripe') || strpos($o->key,'paypal')))
								$p = array('pk'=>'','sk'=>'','sandbox_pk'=>'','sandbox_sk'=>'');
							$changes = (array) $o->value;
							$chkeys = [];
							foreach($changes as $chkey => $change) {
								if($change != 'set')
									$p[$chkey] = sanitize_text_field($change);
								if(('mode' == $chkey) && ('rsvpmaker_paypal_rest_keys' == $o->key))
									$p['sandbox'] = ('sandbox' == $change) ? '1' : '0';
							}
							$mergeresult = $p;
							update_option($o->key,$p);
						}
					}
				}
			}
			if($changes)
				update_option( 'RSVPMAKER_Options',$rsvp_options );
			$response = array('changes'=>$changes,'actions'=>$actions,'data'=>$data,'status'=>$status,'mergeresult'=>$mergeresult);
			return new WP_REST_Response( $response , 200 );	
		}

			$response['gateways'] = array();
			$gateways = get_rsvpmaker_payment_options ();
			foreach($gateways as $gateway)
			$response['gateways'][] = array('value'=>$gateway,'label'=>$gateway);
			$response['chosen_gateway'] = get_rsvpmaker_payment_gateway ();
			$stripe = get_option('rsvpmaker_stripe_keys');
			if(!is_array($stripe))
				{
					$response['stripe']['sk'] = '';
					$response['stripe']['pk'] = '';
					$response['stripe']['sandbox_sk'] = '';
					$response['stripe']['sandbox_pk'] = '';
					$response['stripe']['mode'] = 'production';
				}
			else {
				if(!empty($stripe['pk']) && !empty($stripe['sk'])) {
					$response['stripe']['sk'] = 'set';
					$response['stripe']['pk'] = 'set';	
					$response['stripe']['webhook'] = 'set';	
				}
				else {
					$response['stripe']['sk'] = '';
					$response['stripe']['pk'] = '';	
					$response['stripe']['webhook'] = '';
				}		
				if(!empty($stripe['sandbox_pk']) && !empty($stripe['sandbox_sk'])) {
					$response['stripe']['sandbox_sk'] = 'set';
					$response['stripe']['sandbox_pk'] = 'set';	
					$response['stripe']['sandbox_webhook'] = 'set';	
				}
				else {
					$response['stripe']['sandbox_sk'] = '';
					$response['stripe']['sandbox_pk'] = '';	
					$response['stripe']['sandbox_webhook'] = '';	
				}		
				$response['stripe']['mode'] = (empty($stripe['mode'])) ? 'production' : $stripe['mode'];
				$response['stripe']['notify'] = (empty($stripe['notify'])) ? '' : $stripe['notify'];
			}
			$pp = get_option('rsvpmaker_paypal_rest_keys');
			if(!is_array($pp))
				{
					$response['paypal']['client_id'] = '';
					$response['paypal']['client_secret'] = '';
					$response['paypal']['sandbox_client_id'] = '';
					$response['paypal']['sandbox_client_secret'] = '';
					$response['paypal']['funding_sources'] = '';
					$response['paypal']['excluded_funding_sources'] = '';
					$response['paypal']['sandbox'] = 0;//0 for production
					$response['paypal']['mode'] = 'production';
				}
			else {
				if (!empty($pp['client_id']) && !empty($pp['client_secret']))
				{
					$response['paypal']['client_id'] = 'set';
					$response['paypal']['client_secret'] = 'set';
				}
				else
				{
					$response['paypal']['client_id'] = '';
					$response['paypal']['client_secret'] = '';
				}
				if (!empty($pp['sandbox_client_id']) && !empty($pp['sandbox_client_secret']))
				{
					$response['paypal']['sandbox_client_id'] = 'set';
					$response['paypal']['sandbox_client_secret'] = 'set';
				}
				else
				{
					$response['paypal']['sandbox_client_id'] = '';
					$response['paypal']['sandbox_client_secret'] = '';
				}
				$response['paypal']['mode'] = ($pp['sandbox']) ? 'sandbox' : 'production';
				$response['paypal']['funding_sources'] = empty($pp['funding_sources']) ? '' : $pp['funding_sources'];
				$response['paypal']['excluded_funding_sources'] = empty($pp['excluded_funding_sources']) ? '' : $pp['excluded_funding_sources'];
				$response['paypal']['webhook'] = empty($pp['webhook']) ? trailingslashit( home_url( 'wp-json/rsvpmaker/v1/paypal_webhook' ) ) : $pp['webhook'];
			}

		$response['rsvp_options'] = $rsvp_options;
		$email = get_option('admin_email');
		// default values
		$options = array(
		'chimp-key' => ''
		,'chimp-list' => ''
		,'chimp_add_new_users' => false
		,"add_notify" => $email
		);
		$response['chimp'] = get_option('chimp',$options);
		if($response['chimp'] && !empty($response['chimp']['chimp-key']) )
			$response['chimp_lists'] = rsvpmaker_mailchimp_list_array($response['chimp']['chimp-key']);
		else
			$response['chimp_lists'] = [];
		$response['test'] = 'x';
		$response['smtp_test'] = admin_url('options-general.php?page=rsvpmaker_settings&smtptest=1');
		$response['mailing_list_settings'] = admin_url('options-general.php?page=rsvpmaker_settings');
		$response['current_user_id'] = $current_user->ID;
		$response['current_user_email'] = $current_user->user_email;
		$response['edit_url'] = admin_url('post.php?action=edit&post=');
		$c = get_post($rsvp_options['rsvp_confirm']);
		$c = ($c && !empty($c->post_content)) ? do_blocks($c->post_content) : '<p>Error retrieving message.</p>';
		$response['confirmation_message'] = $c;
		$response['stylesheet_url'] = plugins_url('rsvpmaker/style.css');

		$postmark = get_rsvpmaker_postmark_options();
		$response['group_email'] = array(
			'active' => (int) get_option('rsvpmaker_discussion_active'),
			'server' => get_option('rsvpmaker_discussion_server', '{localhost:995/pop3/ssl/novalidate-cert}'),
			'queue_limit' => (int) get_option('rsvpmaker_email_queue_limit', 10),
			'postmark_handle_incoming' => !empty($postmark['handle_incoming']),
			'is_toastmasters' => (function_exists('is_plugin_active')) ? is_plugin_active('rsvpmaker-for-toastmasters/rsvpmaker-for-toastmasters.php') : false,
			'member' => get_option('rsvpmaker_discussion_member', array('user' => '', 'password' => '', 'subject_prefix' => 'Members:'.get_option('blogname'), 'whitelist' => '', 'blocked' => '', 'additional_recipients' => '')),
			'officer' => get_option('rsvpmaker_discussion_officer', array('user' => '', 'password' => '', 'subject_prefix' => 'Officer:'.get_option('blogname'), 'whitelist' => '', 'blocked' => '', 'additional_recipients' => '')),
			'extra' => get_option('rsvpmaker_discussion_extra', array('user' => '', 'password' => '', 'subject_prefix' => '', 'whitelist' => get_option('admin_email'), 'blocked' => '', 'additional_recipients' => '')),
			'bot' => get_option('rsvpmaker_discussion_bot', array('user' => '', 'password' => '', 'subject_prefix' => '', 'whitelist' => get_option('admin_email'), 'blocked' => '', 'additional_recipients' => '')),
		);

		$mailpoet_api_class = '\\MailPoet\\API\\API';
		$mailpoet_enabled = class_exists($mailpoet_api_class) && is_callable(array($mailpoet_api_class, 'MP'));
		$response['mailpoet'] = array(
			'enabled' => $mailpoet_enabled,
			'selected_list' => (int) get_option('rsvpmaker_mailpoet_list'),
			'lists' => array(),
		);
		if($response['mailpoet']['enabled']) {
			try {
				$mailpoet_api = call_user_func(array($mailpoet_api_class, 'MP'), 'v1');
				if(is_object($mailpoet_api) && method_exists($mailpoet_api, 'getLists')) {
					$lists = $mailpoet_api->getLists();
					if(is_array($lists)) {
						foreach($lists as $list) {
							if(!empty($list['id']) && !empty($list['name'])) {
								$response['mailpoet']['lists'][] = array(
									'value' => (int) $list['id'],
									'label' => sanitize_text_field($list['name']),
								);
							}
						}
					}
				}
				else {
					$response['mailpoet']['enabled'] = false;
					$response['mailpoet']['error'] = 'MailPoet API incompatibility: getLists not available.';
				}
			}
			catch(Exception $e) {
				$response['mailpoet']['enabled'] = false;
				$response['mailpoet']['error'] = $e->getMessage();
			}
		}

		$response['email_role_caps'] = array();
		if(!function_exists('get_editable_roles') && defined('ABSPATH')) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		$allroles = function_exists('get_editable_roles') ? get_editable_roles() : array();
		foreach($allroles as $slug => $properties) {
			$level = 'none';
			if('administrator' == $slug) {
				continue;
			}
			$response[$slug.'_email_role_caps'] = $properties['capabilities'];
			if(isset($properties['capabilities']['publish_rsvpemails'])) {
				$level = 'publish';
			}
			elseif(isset($properties['capabilities']['edit_rsvpemails'])) {
				$level = 'edit';
			}
			$response['email_role_caps'][] = array(
				'slug' => $slug,
				'name' => $properties['name'],
				'level' => $level,
			);
		}
		return new WP_REST_Response( $response, 200 );
	}
}

class RSVP_Chimp_Lists extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'chimp_lists';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$chimp = get_option('chimp');
		if($chimp && !empty($chimp['chimp-key']) )
			$response['chimp_lists'] = rsvpmaker_mailchimp_list_array($chimp['chimp-key']);
		else
			$response['chimp_lists'] = [];
		return new WP_REST_Response( $response, 200 );
	}
}

function sanitize_rsvpopt($value) {
	if(is_array($value)) {
		$output = array();
		foreach($value as $key => $item) {
			$output[sanitize_key($key)] = sanitize_rsvpopt($item);
		}
		return $output;
	}

	if(is_object($value)) {
		return sanitize_rsvpopt((array) $value);
	}

	if(is_bool($value) || is_int($value) || is_float($value)) {
		return $value;
	}

	$value = (string) $value;
	if(strpos($value,'</') !== false)
		$value = wp_kses_post($value);
	elseif(strpos($value,"\n") !== false)
		$value = sanitize_textarea_field($value);
	else
		$value = sanitize_text_field($value);
	return $value;
}

class RSVP_Event_Date extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvp_event_date';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $rsvp_options, $current_user;
		$event_table = $wpdb->prefix.'rsvpmaker_event';
		$post_id = $event_id = intval($_GET['event_id']);
		$type = get_post_type($post_id);
		$rsvpmeta = array("_rsvp_to", "_rsvp_instructions", "simple_price", "simple_price_label", "venue", "_sked_minutes", "_sked_stop", "_sked_duration", "_payment_gateway", "_rsvp_currency", "_rsvp_end_display", "_sked_start_time", "_sked_end");
		$rsvpnumber = array("_rsvp_max", "_template_start_hour", "_template_start_minutes", "_sked_hour", "rsvp_tx_template", "_rsvp_deadline_daysbefore", "_rsvp_deadline_hours", "_rsvp_reg_daysbefore", "_rsvp_reg_hours","_rsvp_start", "_rsvp_deadline");
		$rsvpbool = array("_rsvp_on","_rsvp_show_attendees", "_rsvp_count_party", "_add_timezone", "_convert_timezone", "_calendar_icons", "_rsvp_rsvpmaker_send_confirmation_email", "_rsvp_confirmation_after_payment", "_rsvp_confirmation_include_event", "_rsvp_count", "_rsvp_yesno", "_rsvp_login_required", "_rsvp_form_show_date","rsvpautorenew",'_rsvp_draft_initialized');
		$templatemeta = array("_sked_Varies", "_sked_First", "_sked_Second", "_sked_Third", "_sked_Fourth", "_sked_Last", "_sked_Every", "_sked_Even", "_sked_Odd", "_sked_Fifth", "_sked_Sunday", "_sked_Monday", "_sked_Tuesday", "_sked_Wednesday", "_sked_Thursday", "_sked_Friday", "_sked_Saturday", "rsvpautorenew");
		$json = file_get_contents('php://input');
		if(!empty($_POST) || !empty($json))
		{
			if(!current_user_can('edit_post',$event_id))
			return new WP_REST_Response( 'user does not have editing rights for this event', 401 );
		}
		$status = $upsql = '';
		$event = get_rsvpmaker_event($event_id);
		$timezone = (!empty($event->timezone)) ? $event->timezone : get_option('timezone_string');
		if(!empty($json)) {
			delete_transient('rsvpmakers');
			$data = json_decode(trim($json));
			update_post_meta($event_id,'_rsvp_draft_initialized',true);
			if(isset($data->timezone))
			{
				$timezone = sanitize_text_field($data->timezone);
				$event->timezone = $timezone;
				if ('rsvpmaker_template' == $type) {
					update_post_meta($event_id,'timezone',$timezone);
				}
				else
					$nv['timezone'] = $timezone;
			}

			if(isset($data->date)) //retry submission
			{
				$ts_start = rsvpmaker_strtotime($data->date, $timezone);
				if(empty($data->enddate) || $data->enddate < $data->date) {
					$data->enddate = $data->date;
					$ts_end = $ts_start + 3600; // default to one hour
					$data->enddate = rsvpmaker_date('Y-m-d H:i:s',$ts_end,$timezone);
				}
				else
					$ts_end = rsvpmaker_strtotime($data->enddate,$timezone);
				$nv['date'] = $data->date;
				$nv['enddate'] = $data->enddate;
				$nv['ts_start'] = $ts_start;
				$nv['ts_end'] = $ts_end;
				if($event) {
					$event->date = $data->date;
					$event->enddate = $data->enddate;	
					$event->ts_start = $ts_start;
					$event->ts_end = $ts_end;
				}
				delete_transient('rsvpmakers');
				delete_transient('rsvpmakerdates');
			}
			elseif(isset($data->enddate)) // end date set independently
			{
				$ts_end = rsvpmaker_strtotime($data->enddate,$timezone);
				if($event) {
					if(($event->ts_start > $ts_end)) {
						$event->ts_start = intval($event->ts_start);
						$ts_end = $event->ts_start + HOUR_IN_SECONDS; // default to one hour after start date
						$data->enddate = rsvpmaker_date('Y-m-d H:i:s',$ts_end,$timezone);
					}
					$event->enddate = $data->enddate;
					$event->ts_end = $ts_end;
				}
				$nv['enddate'] = $data->enddate;
				$nv['ts_end'] = $ts_end;
			}
			if(isset($data->display_type)) // end date set independently
			{
				$nv['display_type'] = $data->display_type;
				if($event) {
					$event->display_type = $data->display_type;
				}
			}
			if(isset($data->metaKey) && isset($data->metaValue)) {
				$status = 'updated '.$data->metaKey;
				if(in_array($data->metaKey,$rsvpmeta))
					update_post_meta($post_id,$data->metaKey,sanitize_text_field($data->metaValue));
				elseif(in_array($data->metaKey,$rsvpnumber))
					update_post_meta($post_id,$data->metaKey,intval($data->metaValue));
				elseif(in_array($data->metaKey,$rsvpbool) || in_array($data->metaKey,$templatemeta))
					update_post_meta($post_id,$data->metaKey,boolval($data->metaValue));
				else
					$status = $data->metaKey.' not found';
			}
			if(!empty($nv)) {
				$result = $wpdb->update($event_table,$nv,array('event' => $event_id));
				$upsql = $wpdb->last_query;
				delete_transient('rsvpmakerdates');
			}
		}

		if(!$event) {
			$type = get_post_type($event_id);
			if('rsvpmaker_template' != $type)
			{
				rsvpmaker_add_event_row($event_id,date('Y-m-d H:i:s',strtotime('tomorrow 12:00')),date('Y-m-d H:i:s',strtotime('tomorrow 13:00')),'');
				$event = get_rsvpmaker_event($event_id);
				if(!$event)
					return new WP_REST_Response( array('message'=>'error adding default dates', 'debug'=>var_export($event)), 200 );	
			}
			else
				$event = (object) array('event' => $event_id,'type' => $type);
		}
		$event->upsql = $upsql;
		$event->status = $status;
		$event->tzchoices = timezone_identifiers_list();
		$meta_all = get_post_meta($event_id);
		if(empty($meta_all)) {
			$meta = array();
			foreach($rsvp_options as $key => $values) {
				$meta['using_defaults'] = true;
				$key = '_'.$key;
				if(in_array($key,$rsvpmeta))
					$meta[$key] = $values[0];
				if(in_array($key,$rsvpnumber))
					$meta[$key] = intval($values[0]);
				if(in_array($key,$rsvpbool) || in_array($key,$templatemeta))
					$meta[$key] = boolval($values[0]);
			}			
		}
		else {
			$meta['using_defaults'] = false;
			foreach($meta_all as $key => $values) {
				if(in_array($key,$rsvpmeta))
					$meta[$key] = $values[0];
				if(in_array($key,$rsvpnumber))
					$meta[$key] = intval($values[0]);
				if(in_array($key,$rsvpbool) || in_array($key,$templatemeta))
					$meta[$key] = boolval($values[0]);
				if(!isset($meta['rsvp_on']))
					$meta['rsvp_on'] = boolval(get_post_meta($post_id,'_rsvp_on',true));
			}
		}
		foreach($rsvpmeta as $key) {
			if(empty($meta[$key]))
				$meta[$key] = '';
		}
		foreach($rsvpnumber as $key) {
			if(empty($meta[$key]))
				$meta[$key] = 0;
		}
		foreach($rsvpbool as $key) {
			if(empty($meta[$key]))
				$meta[$key] = false;
		}
		if ('rsvpmaker_template' == $type) {
			$specific_week_meta = array('_sked_First', '_sked_Second', '_sked_Third', '_sked_Fourth', '_sked_Last', '_sked_Every', '_sked_Even', '_sked_Odd', '_sked_Fifth');
			foreach($templatemeta as $key) {
				if(empty($meta[$key]))
					$meta[$key] = false;
			}
			$has_specific_week_pattern = false;
			foreach($specific_week_meta as $key) {
				if(!empty($meta[$key])) {
					$has_specific_week_pattern = true;
					break;
				}
			}
			if($has_specific_week_pattern) {
				if(!empty($meta['_sked_Varies'])) {
					$meta['_sked_Varies'] = false;
					update_post_meta($post_id,'_sked_Varies',false);
				}
			}
			elseif(empty($meta['_sked_Varies'])) {
				$meta['_sked_Varies'] = true;
				update_post_meta($post_id,'_sked_Varies',true);
			}
			if(empty($meta['_sked_start_time']))
			{
				if(empty($meta_all['_sked_hour'][0])) {
					$meta['_sked_start_time'] = $rsvp_options['defaulthour'].':'.$rsvp_options['defaultmin'];
					$t = strtotime('today '.$meta['_sked_start_time']);
					$meta['_sked_start_time'] = date('H:i:s',$t);
					$meta['_sked_end'] = date('H:i:s',$t + HOUR_IN_SECONDS);
				}
				else {
					$meta['_sked_start_time'] = $meta_all['_sked_hour'][0].':'.$meta_all['_sked_minutes'][0];
					$t = strtotime('today '.$meta['_sked_start_time']);
					$meta['_sked_start_time'] = date('H:i:s',$t);
					$end = empty($meta['_sked_end']) ? $t + HOUR_IN_SECONDS : strtotime($meta['_sked_end']);
					if($t > $end)
						$end = $t + HOUR_IN_SECONDS;
					$meta['_sked_end'] = date('H:i:s',$end);
				}
			}
			//sanity check
			$t = strtotime($meta['_sked_start_time']);
			$end = (empty($meta['_sked_end'])) ? 0 : strtotime($meta['_sked_end']);
			if($t > $end)
			{
			$end = $t + HOUR_IN_SECONDS;
			$meta['_sked_end'] = date('H:i:s',$end);
			update_post_meta($post_id,'_sked_end',$meta['_sked_end']);
			}
		}
		if ('rsvpmaker_template' == $type) {
			$event->timezone = get_post_meta($event_id,'_timezone',true);
			if(empty($event->timezone)) {
				$event->timezone = wp_timezone_string();
				update_post_meta($event_id,'_timezone',$event->timezone);
			}
		}
		$event->meta = $meta;
		$event->has_template = rsvpmaker_has_template($event_id);
		$event->template_edit = ($event->has_template) ? admin_url('post.php?action=edit&post='.$event->has_template) : '';
		$form_id = get_post_meta($event_id,'_rsvp_form',true);
		$event->form_id = ($form_id) ? $form_id : $rsvp_options['rsvp_form'];
		$event->default_form = empty($form_id) || $form_id == $rsvp_options['rsvp_form'];
		$conf_id = get_post_meta($event_id,'_rsvp_confirm',true);
		$event->default_confirmation = empty($conf_id) || $conf_id == $rsvp_options['rsvp_confirm'];

		return new WP_REST_Response( $event , 200 );	
	}
}

class RSVP_Confirm_Remind extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'confirm_remind';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $current_user, $post, $rsvp_options;
		$template_id = intval(get_post_meta($post->ID,'_meet_recur',true));
		$status = '';
		$post_id= intval($_GET['event_id']);
		$json = file_get_contents('php://input');
		if(!empty($_POST) || !empty($json))
		{
			if(!current_user_can('edit_post',$post_id))
			return new WP_REST_Response( 'user does not have editing rights for this event', 401 );
		}
		if(!empty($json)) {
			$data = json_decode($json);
			if('customize' == $data->action) {
				$old = get_post($data->source);
				$new['post_content'] = $old->post_content;
				$new['post_type'] = 'rsvpemail';
				$new['post_author'] = $current_user->ID;
				$new['post_status'] = 'publish';
				$new['post_parent'] = $data->event_id;
				$new['post_title'] = $data->type.' for '.$post_id;
				$id = wp_insert_post($new);
				update_post_meta($post_id,'_rsvp_confirm',$id);
			}
			if('add_payment_confirmation' == $data->action) {
				$old = get_post($data->source);
				$new['post_content'] = $old->post_content;
				$new['post_type'] = 'rsvpemail';
				$new['post_author'] = $current_user->ID;
				$new['post_status'] = 'publish';
				$new['post_parent'] = $data->event_id;
				$new['post_title'] = $data->type.' for '.$post_id;
				$id = wp_insert_post($new);
				$status .= ' added payment confirmation ' .$id;
				update_post_meta($post_id,'payment_confirmation_message',$id);
			}
			elseif('add_reminder' == $data->action) {
				$hours = $data->hours;
				$event_title = get_the_title($post_id);
				if('before' == $data->beforeafter)
				{
					$hours = 0 - $hours;
					$new['post_title'] = 'Reminder: '. $event_title;
				}
				else {
					$new['post_title'] = 'Follow up: '. $event_title;
				}
				$old = get_post($data->source);
				$new['post_content'] = $old->post_content;
				$new['post_type'] = 'rsvpemail';
				$new['post_author'] = $current_user->ID;
				$new['post_status'] = 'publish';
				$new['post_parent'] = $data->event_id;
				$id = wp_insert_post($new);
				$status .= ' added reminder ' .$id.' hours: '.$hours;
				update_post_meta($post_id,'_rsvp_reminder_msg_'.$hours,$id);
				rsvpmaker_reminder_cron($hours, get_rsvp_date($post_id), $post_id);
			}
			elseif('delete_reminder' == $data->action) {
				$hours = (int) $data->hours;
				$key = '_rsvp_reminder_msg_'.$hours;
				$reminder_id = (int) get_post_meta($post_id,$key,true);
				delete_post_meta($post_id,$key);
				delete_post_meta($post_id,'_rsvp_reminder_subject_'.$hours);
				wp_clear_scheduled_hook( 'rsvpmaker_send_reminder_email', array( $post_id, $hours ) );
				if($reminder_id) {
					$rpost = get_post($reminder_id);
					if($rpost && ($rpost->post_type == 'rsvpemail') && ((int) $rpost->post_parent === (int) $post_id))
						wp_trash_post($reminder_id);
				}
				$status .= ' deleted reminder hours: '.$hours;
			}
		}
		$confirm_post = rsvp_get_confirm( $post_id, true );
		if(isset($data->action) && 'custom_confirm' == $data->action) {
			$response['copied'] = $confirm_post->post_title;
			$updated['post_title'] = 'Confirmation:'.$post->post_title.' ('.$post_id.')';
			$updated['post_type'] = 'rsvpemail';
			$updated['post_author'] = $current_user->ID;
			$updated['post_content'] = $confirm_post->post_content;
			$updated['post_status'] = 'publish';
			$updated['post_parent'] = $post_id;
			$confirm_id = wp_insert_post($updated);
			$updated['ID'] = $confirm_id;
			$confirm_post = (object) $updated;
			update_post_meta($post_id,'_rsvp_confirm',$confirm_id);
		}
		if($post_id && $post_id == $confirm_post->post_parent) {
			$response['confirmation_source'] = 'custom';
		}
		elseif($template_id == $confirm_post->post_parent) {
			$response['confirmation_source'] = 'inherited from template';
		}
		elseif($rsvp_options['rsvp_confirm'] == $confirm_post->post_parent) {
			$response['confirmation_source'] = 'default from RSVPMaker Settings';
		}
		else {
			$response['confirmation_source'] = '?';
		}

$response["confirmation"] = $confirm_post;
$response['confirmation']->html = do_blocks($response["confirmation"]->post_content);
$response['reminder'] = [];
$sql = $wpdb->prepare("SELECT * FROM %i WHERE post_id=%d AND meta_key LIKE '_rsvp_reminder_msg_%' ORDER BY meta_key",$wpdb->postmeta,$post_id);
$results = $wpdb->get_results($sql);
if($results)
{
	foreach($results as $row) {
		//$hour = 
		$rpost = get_post($row->meta_value);
		if($rpost) {
			$rpost->hour = str_replace('_rsvp_reminder_msg_','',$row->meta_key);
			$rpost->html = do_blocks($rpost->post_content);
			$response['reminder'][] = $rpost;
		}
	}
}

$payment_confirmation = (int) get_post_meta($post_id,'payment_confirmation_message',true);
$response['payment_confirmation'] = null;
if($payment_confirmation)
{
	$pconf = get_post($payment_confirmation);
	if($pconf) {
	$response['payment_confirmation'] = $pconf;
	$response['payment_confirmation']->html = do_blocks($pconf->post_content);
	}
}
$response['edit_url'] = admin_url('post.php?action=edit&post=');
$response['status'] = $status;
return new WP_REST_Response( $response, 200 );	

	}//end handle
}//end class

class RSVP_Pricing extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'pricing';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;// current_user_can('edit_posts');
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $current_user;
		$status = '';
		$post_id= intval($_GET['event_id']);
		$json = file_get_contents('php://input');
		if(!empty($_POST) || !empty($json))
		{
			if(!current_user_can('edit_post',$post_id))
			return new WP_REST_Response( 'user does not have editing rights for this event', 401 );
		}
		if(!empty($json)) {
			$data = json_decode($json);
			if('pricing' == $data->update) {
				$change = array_filter($data->change,'rsvp_pricing_deleted');
				$change = array_map('rsvp_pricing_ts', $change);
				$status .= 'change: '.var_export($change, true);
				update_post_meta($post_id,'pricing',$change);
			}
			if('item_prices' == $data->update) {
				update_post_meta($post_id,'_rsvp_item_prices',$data->change);
			}
			if('coupon_codes' == $data->update) {
				$status .= 'change: '.var_export($data->change, true);
				delete_post_meta( $post_id, '_rsvp_coupon_code' );
				delete_post_meta( $post_id, '_rsvp_coupon_method' );
				delete_post_meta( $post_id, '_rsvp_coupon_discount' );	
				foreach($data->change->coupon_codes as $index => $code) {
					add_post_meta( $post_id, '_rsvp_coupon_code', $code );
					add_post_meta( $post_id, '_rsvp_coupon_method', $data->change->coupon_methods[$index] );
					add_post_meta( $post_id, '_rsvp_coupon_discount', $data->change->coupon_discounts[$index] );	
				}

				update_post_meta($post_id,'_rsvp_coupons',(array) $data->change);
			}
		}
		$pricing = rsvp_get_pricing($post_id);
		//if(sizeof($pricing) && $pricing[0]->price)
		$response['pricing'] = $pricing;
		$form = get_post(get_post_meta($post_id,'_rsvp_form',true));
		if($form and isset($form->post_content))		
		$response['form_fields'] = rsvpmaker_data_from_document($form->post_content);	
		$response['item_prices'] = rsvpmaker_item_pricing($post_id);
		$coupon_codes = get_post_meta( $post_id, '_rsvp_coupon_code' );
		$coupon_methods = get_post_meta( $post_id, '_rsvp_coupon_method' );
		$coupon_discounts = get_post_meta( $post_id, '_rsvp_coupon_discount' );		
		$response['coupon_codes'] = is_array($coupon_codes) ? $coupon_codes : [];
		$response['coupon_methods'] = is_array($coupon_methods) ? $coupon_methods : [];
		$response['coupon_discounts'] = is_array($coupon_discounts) ? $coupon_discounts : [];
		$response['status'] = $status;
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_Editor_Loop_Excerpt extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'excerpt/(?P<post_id>[A-Z0-9a-z_\-]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;// current_user_can('edit_posts');
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	global $post;
	$backup = $post;
	$post_id = $request['post_id'];
	$post = get_post($post_id);
	$response['post_id'] = $post_id;
	$response['rsvp_on'] = (get_post_meta($post_id,'_rsvp_on',true)) ? '<div class="rsvp_button">'.get_rsvp_link( $post_id ).'</div>' : '';
	$terms = get_the_term_list( $post_id, 'rsvpmaker-type', '', ', ', ' ' );
	if ( $terms && is_string( $terms ) ) {
		$response['types'] = esc_html__( 'Event Types', 'rsvpmaker' ).': '.$terms;
	}
	else
		$response['types'] = '';
	$d = rsvp_date_block( $post_id, get_post_custom( $post_id ) );
	$response['dateblock'] = $d['dateblock'];
	$max = (isset($_GET['max'])) ? intval($_GET['max']) : 55;
	$response["excerpt"] = strip_tags(rsvpmaker_excerpt_body($post, $max));
	$post = $backup;
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_Title_Date extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'title-date/(?P<post_id>[A-Z0-9a-z_\-]+)';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;// current_user_can('edit_posts');
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	global $post, $rsvp_options;
	$backup = $post;
	$post_id = $request['post_id'];
	$post = get_post($post_id);
	$response['title'] = $post->post_title;
	$event = get_rsvpmaker_event($post_id);
	$response['date'] = rsvpmaker_date($rsvp_options['long_date'],$event->ts_start,$event->timezone);
	$response['time'] = rsvpmaker_date($rsvp_options['time_format'],$event->ts_start,$event->timezone);
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_Calendar extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'calendar';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	$atts = $_GET;
	$atts['calendar_block'] = true;
	$response['calendar'] = rsvpmaker_calendar($atts);
	$response['calendar'] = preg_replace('/href="[^"]+"/','href="#"',$response['calendar']); //disable links in editor preview
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_Date_Block extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'dateblock';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	global $wp_query, $post;
	$atts = $_GET;
	$response['dateblock'] = rsvpdateblock($atts);
	if(strpos($response['dateblock'],'tz_converter'))
		$response['dateblock'] = preg_replace('/<div class="tz_converter"([^<]+)/','<div class="tz_converter"$1<a href="#">Show in My Time Zone</a>',$response['dateblock']);
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_Date_Element extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'date-element';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	global $wp_query, $post;
	$formats = ["l F j, Y g:i A", "l F j, g:i A", "M j g:i A","l g:i A","g:i A","H:i"];
	$atts = $_GET;
	if(isset($atts['start_format']) && !in_array($atts['start_format'],$formats)) {
		$formats[] = $atts['start_format'];
	}
	if(isset($atts['end_format']) && !in_array($atts['end_format'],$formats)) {
		$formats[] = $atts['end_format'];
	}
	$atts['editor'] = 1;
	$post = get_post(intval($atts['post_id']));
	$event = get_rsvpmaker_event(intval($atts['post_id']));
	if(empty($event) || empty($post)) {
		return;
	}
	$post->date = $event->date;
	$post->enddate = $event->enddate;
	$post->ts_start = $event->ts_start;
	$post->ts_end = $event->ts_end;
	$post->timezone = $event->timezone;
	foreach($formats as $format) {
		$response['start_formats'][] = array('value'=>$format,'label'=>rsvpmaker_date($format,$event->ts_start,$event->timezone));
		$response['end_formats'][] = array('value'=>$format,'label'=>rsvpmaker_date($format,$event->ts_end,$event->timezone));
	}		
	$response['element'] = rsvpmaker_date_element($atts);
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_Preview extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'upcoming_preview';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	global $wp_query;
	$atts = $_GET;
	$atts['calendar_block'] = true;
	$response['calendar'] = rsvpmaker_upcoming($atts);
	$response['calendar'] = preg_replace('/href="[^"]+"/','href="#"',$response['calendar']); //disable links in editor preview
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

function rsvp_pricing_deleted($row) {
	if(!is_object($row) || empty($row->price))
		return false;
	return true;
}

function rsvp_pricing_ts ($row) {
	if(!is_object($row) || empty($row->price))
		$row = null;
	elseif(!empty($row->deadlineDate)) {
		$string = $row->deadlineDate.' ';
		$string .= ($row->deadlineTime) ? $row->deadlineTime : '23:59';
		$row->price_deadline = rsvpmaker_strtotime($string);
	}
	else
		$row->price_deadline = null;
	return $row;
}

function rsvp_pricing_date_time($row) {
	global $rsvp_options;
	if($row->price_deadline)
	{
		$row->deadlineDate = rsvpmaker_date('Y-m-d',$row->price_deadline);
		$row->deadlineTime = rsvpmaker_date('H:i:s',$row->price_deadline);
		$row->niceDeadline = rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$row->price_deadline);
	}
	else
		$row->deadlineDate = $row->deadlineTime = '';
	$row->price = number_format((float) $row->price,2,'.','');
	$row->filtered= true;
	return $row;
}

function rsvp_get_pricing($post_id) {
	$p = (isset($_GET['reset'])) ? null : get_post_meta($post_id,'pricing',true);
	if($p && is_array($p))
	{
		$pricing = $p;
	}
	else {
		$pricing = [];
		$per = get_post_meta($post_id,'_per',true);
		if(!empty($per) && !empty($per['unit'])) {
			foreach($per['unit'] as $index => $unit)
			{
				$price = $per['price'][$index];
				$price_deadline = empty($per['price_deadline'][$index]) ? '' : $per['price_deadline'][$index];
				$price_multiple = empty($per['price_multiple'][$index]) ? 1 : $per['price_multiple'][$index];
				$pricing[] = (object) array('unit'=>$unit,'price'=>$price,'price_deadline'=>$price_deadline,'price_multiple'=>$price_multiple);
			}
	}	
	}
$pricing = array_map('rsvp_pricing_date_time',$pricing);
usort($pricing,'rsvp_price_compare');
if(!empty($per)) {//update from old format
	update_post_meta($post_id,'pricing',$pricing);
}
$pricing = array_filter($pricing,'rsvp_pricing_no_zeroes');
return $pricing;
}

function rsvp_pricing_no_zeroes($pricing) {
	return intval($pricing->price);
}

function rsvp_price_compare ($a,$b) {
	if(empty($a->price_deadline))
		$a->price_deadline = time()+YEAR_IN_SECONDS;
	if(empty($b->price_deadline))
		$b->price_deadline = time()+YEAR_IN_SECONDS;
	return $a->price_deadline - $b->price_deadline;
}

class RSVP_Template_Projected extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'template_projected';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);

	}

	public function get_items_permissions_check( $request ) {
		return true;// current_user_can('edit_posts');
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	$response = get_rsvpmaker_projected_api(intval($_GET['post']));
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

function get_rsvpmaker_projected_api($t) {
	global $rsvp_options,$post;
	$title = get_the_title($t);
	$return = array('title'=>$title,'dates'=>[]);
	$sched_result = rsvpmaker_get_events_by_template( $t );
	$holidays = rsvpmaker_commonHolidays();
	$return['action'] = admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t=' . $t );
	$exists = [];
	$now = time();
	$checkdates = array();
	foreach($sched_result as $event) {
		if($event->ts_start < $now)
			continue;
		$parts = explode(' ',$event->date);
		$exists[] = $event->date;
		$event->note = (isset($holidays[$parts[0]])) ? $holidays[$parts[0]]['name'] : '';
		$template_update = get_post_meta( $event->event, '_updated_from_template', true );
		$event->modified = ( ! empty( $template_update ) && ( $template_update != $event->post_modified ) ) ? esc_html__( 'Modified independently of template. Update could overwrite customizations.', 'rsvpmaker' ) : '';
		$event->dups = rsvpmaker_check_sametime($event->date,$event->event);
		$event->prettydate = rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$event->ts_start,$event->timezone);
		$checkdates[] = rsvpmaker_date('Y-m-d',$event->ts_start,$event->timezone);
		$event->id = $event->event;
		$event->type = 'existing';
		$return['dates'][] = $event;
	}
	$projected = rsvpmaker_get_projected( rsvpmaker_get_template_sked( $t ) );
	if ( $projected && is_array( $projected ) ) {
		foreach ( $projected as $i => $ts ) {
			if($ts < $now)
				continue;
			$check = rsvpmaker_date('Y-m-d',$ts);
			if(in_array($check,$checkdates))
				continue;
			$year = rsvpmaker_date('Y',$ts);
			$month = rsvpmaker_date('m',$ts);
			$day = rsvpmaker_date('d',$ts);
			$datetime = rsvpmaker_date('Y-m-d H:i:s',$ts);
			$date = rsvpmaker_date('Y-m-d',$ts);
			$prettydate = rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$ts);
			$note = (isset($holidays[$date])) ? $holidays[$date]['name'] : '';
			$dups = rsvpmaker_check_sametime($datetime);
			if(!in_array($datetime,$exists))
				$return['dates'][] = array('id'=>'p'.$ts,'type'=>'projected','datetime'=>$datetime,'year'=>$year,'month'=>$month,'day'=>$day,'note'=>$note,'dups'=>$dups);
		} // end for loop
	}
	return $return;
}

class RSVP_Report_API extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'rsvp_report';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

	public function get_items_permissions_check( $request ) {
		$code = sanitize_text_field($_GET['code']);
		$valid_code = get_option('rsvp_report_api_code');
		return (!empty($code)) && ($code == $valid_code);// check for code
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	$response = rsvp_report_api();
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_PayPalPaid extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'paypal_paid';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

	public function get_items_permissions_check( $request ) {
		return true; //($_GET['code'] == get_option('rsvp_report_api_code'));// check for code
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
	$response = rsvpmaker_paypal_verify_rest ();
	return new WP_REST_Response( $response, 200 );
	}//end handle
}//end class

class RSVP_PayPalWebHook extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'paypal_webhook';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

public function get_items_permissions_check( $request ) {
    // 1. Get required PayPal signature headers
    $headers = array_change_key_case( $request->get_headers(), CASE_LOWER );

    $transmission_id   = isset( $headers['paypal_transmission_id'][0] ) ? $headers['paypal_transmission_id'][0] : '';
    $transmission_time = isset( $headers['paypal_transmission_time'][0] ) ? $headers['paypal_transmission_time'][0] : '';
    $transmission_sig  = isset( $headers['paypal_transmission_sig'][0] ) ? $headers['paypal_transmission_sig'][0] : '';
    $cert_url          = isset( $headers['paypal_cert_url'][0] ) ? $headers['paypal_cert_url'][0] : '';
    $auth_algo         = isset( $headers['paypal_auth_algo'][0] ) ? $headers['paypal_auth_algo'][0] : '';

    // Reject if essential headers are missing
    if ( empty( $transmission_id ) || empty( $transmission_time ) || empty( $transmission_sig ) || empty( $cert_url ) ) {
        return new WP_Error( 'paypal_missing_headers', 'Missing required PayPal headers', array( 'status' => 400 ) );
    }

    // 2. Retrieve your stored Webhook ID (from PayPal Developer Dashboard)
	$keys = rsvpmaker_get_rspmaker_paypal_rest_keys();
    $webhook_id = $keys['webhook_id'] ? $keys['webhook_id'] : '';

	rsvpmaker_log('Called PayPal Webhook ID: ' . $webhook_id);

    // 3. Verify signature via PayPal API
    return $this->verify_paypal_signature( array(
        'transmission_id'   => $transmission_id,
        'transmission_time' => $transmission_time,
        'transmission_sig'  => $transmission_sig,
        'cert_url'          => $cert_url,
        'auth_algo'         => $auth_algo,
        'webhook_id'        => $webhook_id,
        'webhook_event'     => $request->get_json_params(),
    ) );
	}

/**
     * Verify PayPal Webhook Signature using PayPal's REST API.
     *
     * @param array $args Array containing headers, webhook ID, and event payload.
     * @return true|WP_Error Returns true if valid, or WP_Error on failure/invalid signature.
     */
    private function verify_paypal_signature( $args ) {
        // Retrieve OAuth credentials (client_id, secret, and sandbox setting)
        $keys        = rsvpmaker_get_rspmaker_paypal_rest_keys();
        $client_id   = ! empty( $keys['client_id'] ) ? $keys['client_id'] : '';
        $secret      = ! empty( $keys['secret'] ) ? $keys['secret'] : '';
        $is_sandbox  = ! empty( $keys['sandbox'] );
        $base_url    = $is_sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';

        if ( empty( $client_id ) || empty( $secret ) ) {
            return new WP_Error( 'paypal_missing_credentials', 'PayPal API credentials missing', array( 'status' => 500 ) );
        }

        // 1. Get OAuth Access Token from PayPal
        $token_response = wp_remote_post( $base_url . '/v1/oauth2/token', array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $secret ),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ),
            'body'    => 'grant_type=client_credentials',
            'timeout' => 15,
        ) );

        if ( is_wp_error( $token_response ) ) {
            return $token_response;
        }

        $token_data = json_decode( wp_remote_retrieve_body( $token_response ), true );
        if ( empty( $token_data['access_token'] ) ) {
            return new WP_Error( 'paypal_auth_failed', 'Failed to retrieve access token from PayPal', array( 'status' => 500 ) );
        }

        $access_token = $token_data['access_token'];

        // 2. Prepare payload for signature verification endpoint
        $verify_payload = array(
            'transmission_id'   => $args['transmission_id'],
            'transmission_time' => $args['transmission_time'],
            'cert_url'          => $args['cert_url'],
            'auth_algo'         => $args['auth_algo'],
            'transmission_sig'  => $args['transmission_sig'],
            'webhook_id'        => $args['webhook_id'],
            'webhook_event'     => $args['webhook_event'],
        );

        // 3. Post to PayPal Verification API
        $verify_response = wp_remote_post( $base_url . '/v1/notifications/verify-webhook-signature', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
            ),
            'body'    => wp_json_encode( $verify_payload ),
            'timeout' => 15,
        ) );

        if ( is_wp_error( $verify_response ) ) {
            return $verify_response;
        }

        $verify_data = json_decode( wp_remote_retrieve_body( $verify_response ), true );

        // 4. Validate verification status
        if ( isset( $verify_data['verification_status'] ) && 'SUCCESS' === $verify_data['verification_status'] ) {
            return true;
        }

        rsvpmaker_log( 'PayPal Signature Verification Failed: ' . wp_json_encode( $verify_data ) );
        return new WP_Error( 'paypal_invalid_signature', 'Invalid PayPal webhook signature', array( 'status' => 401 ) );
    }

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $rsvp_options;
		$params = $request->get_json_params();
		if(!empty($params)) {
			$type = $params['event_type'];
			rsvpmaker_log('PayPal Webhook Event Type: ' . $type);
			if('PAYMENT.CAPTURE.COMPLETED' == $type) {
				$order_id = (empty($params['resource']['supplementary_data']['related_ids']['order_id'])) ? '' : sanitize_text_field($params['resource']['supplementary_data']['related_ids']['order_id']);
				$fee = (empty($params['resource']['seller_receivable_breakdown']['paypal_fee']['value'])) ? '' : sanitize_text_field($params['resource']['seller_receivable_breakdown']['paypal_fee']['value']);
				$gross = (empty($params['resource']['seller_receivable_breakdown']['gross_amount']['value'])) ? '' : sanitize_text_field($params['resource']['seller_receivable_breakdown']['gross_amount']['value']);
				$capture_status = (empty($params['resource']['status'])) ? '' : sanitize_text_field($params['resource']['status']);
				$payer_email = (empty($params['resource']['supplementary_data']['payer']['email_address'])) ? '' : sanitize_text_field($params['resource']['supplementary_data']['payer']['email_address']);
				$rsvpmaker_money = $wpdb->prefix.'rsvpmaker_money';
				$rsvptable = $wpdb->prefix.'rsvpmaker';
				
				error_log('PayPal Webhook: Processing PAYMENT.CAPTURE.COMPLETED - Order ID: ' . $order_id . ', Amount: ' . $gross . ', Status: ' . $capture_status);
				
				$sql_check = $wpdb->prepare("SELECT * FROM %i WHERE transaction_id=%s",$rsvpmaker_money,$order_id);
				$existing = $wpdb->get_row($sql_check);
				
				if ( $existing ) {
					$sql = $wpdb->prepare(
						"UPDATE %i SET fee = %s WHERE transaction_id = %s",
						$rsvpmaker_money,
						$fee,
						$order_id
					);
					error_log('PayPal Webhook: Updating existing money transaction for Order ID: ' . $order_id);
				} else {
					$sql = $wpdb->prepare(
						"INSERT INTO %i (amount, fee, name, transaction_id) VALUES (%s, %s, %s, %s)",
						$rsvpmaker_money,
						$gross,
						$fee,
						'added from webhook',
						$order_id
					);
					error_log('PayPal Webhook: Creating new money transaction for Order ID: ' . $order_id . ', Amount: ' . $gross);
				}
				$wpdb->query($sql);
				
				// Now check if this payment needs to be marked as paid in the RSVP record
				// Search for RSVP records with this transaction ID in their details
				$rsvps_to_update = $wpdb->get_results($wpdb->prepare(
					"SELECT id, details, amountpaid, fee_total FROM %i WHERE details LIKE %s",
					$rsvptable,
					'%' . $wpdb->esc_like($order_id) . '%'
				));
				
				foreach($rsvps_to_update as $rsvp_row) {
					$details = maybe_unserialize($rsvp_row->details);
					
					// Check if this RSVP's payment hasn't been marked as paid yet
					if(!empty($details['paypal_transaction_id']) && $details['paypal_transaction_id'] === $order_id) {
						// Transaction is already recorded in RSVP details
						error_log('PayPal Webhook: RSVP ' . $rsvp_row->id . ' already has transaction ID recorded');
						continue;
					}
					
					// This RSVP needs updating - mark the payment as captured
					$paidbefore = floatval($rsvp_row->amountpaid);
					$fee_total = floatval($rsvp_row->fee_total);
					$paid = $paidbefore + floatval($gross);
					$owed = max(0, $fee_total - $paid);
					
					// Store webhook confirmation details
					if(!is_array($details)) {
						$details = array();
					}
					$details['paypal_transaction_id'] = $order_id;
					$details['paypal_capture_status'] = $capture_status;
					$details['paypal_payment_amount'] = $gross;
					$details['paypal_payment_confirmed_by_webhook'] = current_time('mysql');
					
					$update_sql = $wpdb->prepare(
						"UPDATE %i SET amountpaid=%s, owed=%s, details=%s WHERE id=%d",
						$rsvptable,
						$paid,
						$owed,
						maybe_serialize($details),
						$rsvp_row->id
					);
					
					$result = $wpdb->query($update_sql);
					
					if($result === false) {
						error_log('PayPal Webhook: ERROR updating RSVP ' . $rsvp_row->id . ' - ' . $wpdb->last_error);
					} else {
						error_log('PayPal Webhook: Successfully updated RSVP ' . $rsvp_row->id . ' - marked as paid. Previous: ' . $paidbefore . ', Now: ' . $paid . ', Owed: ' . $owed);
						
						// Send receipt email if not already sent
						do_action('rsvpmaker_paypal_webhook_confirmation', $rsvp_row->id, $order_id);
					}
				}
				
				rsvpmaker_log('PayPal Webhook Completed for Order ID: ' . $order_id);
			}
		} 
	return new WP_REST_Response( [], 200 );
	}//end handle
}//end class

class RSVP_CopyDefaults extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'copy_defaults';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

	public function get_items_permissions_check( $request ) {
		return current_user_can('manage_options');
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		$filter = $request->get_param('filter');
		if(!is_array($filter))
			$filter = array();
		$filter = array_map('sanitize_text_field',$filter);
		$found = '';
		$templates = rsvpmaker_get_templates();
		$events = rsvpmaker_get_future_events();
		foreach($templates as $post) {
			rsvpmaker_defaults_for_post($post->ID,$filter);
			if(!empty($found))
				$found .= ', ';
			$found .= 'template: '.$post->post_title;
		}
		foreach($events as $post) {
			rsvpmaker_defaults_for_post($post->ID,$filter);
			if(!empty($found))
				$found .= ', ';
			$found .= $post->post_title.' '.$post->date;
		}
		if(!empty($found) && !empty($filter)) {
			$found = 'filter: '.implode(', ',$filter).' '.$found;
		}
		$response = array('updated'=>'Updated: '.$found);
	return new WP_REST_Response($response, 200 );
	}//end handle
}//end class

class RSVP_Contact_Form extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'contact_form';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

	public function get_items_permissions_check( $request ) {
		global $current_user;
		$current_user = get_userdata(intval($_POST['user_id']));
		return (empty($_POST['extra_special_discount_code']) && wp_verify_nonce( $_POST['contact_confidential'], 'rsvpmaker_contact' ));
	}

	public function get_items( $request ) {
	rsvpmaker_debug_log($_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'],'rsvpmaker_api');
		global $wpdb, $current_user, $rsvp_options;
		$postdata = $_POST;
		if(!empty($postdata['contact_subject']))
			$rsvp['subject'] = sanitize_text_field($postdata['contact_subject']);
		$post_id = intval($postdata['post_id']);
		$post = get_post($post_id);
		$unique_id = (empty($postdata['form_id'])) ? '' : sanitize_text_field($postdata['form_id']);
		$rsvp_form_id = intval($postdata['rsvp_form_id']);
		$is_order = empty($postdata['is_order']) ? false : sanitize_text_field($postdata['is_order']);
		$gateway = (empty($postdata['gateway'])) ? '' : sanitize_text_field($postdata['gateway']);
		$email_to = $rsvp_options['rsvp_to'];
		$prefix = 'Contact';
		$attributes = [];
		if($unique_id) {
			$regex = '/{[^}]+'.$unique_id.'[^}]+}/';
			preg_match($regex,$post->post_content,$match);
			if($match) {
				$attributes = (array) json_decode($match[0]);
				if(!empty($attributes['email']))
					$email_to = sanitize_text_field($attributes['email']);
				if(!empty($attributes['subject_prefix']))
					$prefix = sanitize_text_field($attributes['subject_prefix']);
			}
		}
		foreach ( $postdata['profile'] as $name => $value ) {
			$rsvp[ $name ] = sanitize_text_field( $value );
		}
		$note = (empty($postdata['note'])) ? '' : sanitize_textarea_field($postdata['note']);
		if(!$note && empty($postdata['sale_item_amount']))
			return new WP_REST_Response(array('no_note'=>1), 200 );
		if ( ! is_admin() && ! empty( $rsvp_options['rsvp_recaptcha_site_key'] ) && ! empty( $rsvp_options['rsvp_recaptcha_secret'] ) ) {
			if ( ! rsvpmaker_recaptcha_check( $rsvp_options['rsvp_recaptcha_site_key'], $rsvp_options['rsvp_recaptcha_secret'] ) ) {
				return new WP_REST_Response(array('error'=>'Failed security check'), 200 );
			}
		}
		if ( isset( $postdata['required'] ) || empty( $rsvp['email'] ) ) {
			if(isset( $postdata['required'] ))
			$required = explode( ',', $postdata['required'] );
			else
			$required = array();

			if ( ! in_array( 'email', $required ) ) {
				$required[] = 'email';
			}

			$missing = '';

			if(!empty($required))
			foreach ( $required as $r ) {
				$r = sanitize_text_field($r);
				if ( empty( $rsvp[ $r ] ) ) {
					$missing .= $r . ' ';
				}
			}

			if ( $missing != '' ) {
				return new WP_REST_Response(array('error'=>'missing fields: '.$missing), 200 );
			}
		}
		if ( ! isset( $rsvp['first'] ) ) {
			$rsvp['first'] = '';
		}

		if ( ! isset( $rsvp['last'] ) ) {
			$rsvp['last'] = '';
		}
		if ( !is_email($rsvp['email']) ) {
			return new WP_REST_Response(array('error'=>'not a valid email: '.$rsvp['email']), 200 );
		}
		$nv = array('first'=>$rsvp['first'], 'last'=>$rsvp['last'], 'email'=>$rsvp['email'], 'event'=>0, 'note' => $note, 'details'=>serialize( $rsvp ),'user_id'=>$current_user->ID,'note'=>$note, 'form_id'=>$rsvp_form_id);
		$wpdb->insert($wpdb->prefix.'rsvpmaker',$nv);
		$id = $wpdb->insert_id;
		$sitename = get_option('sitename');
		rsvpmaker_capture_email( $rsvp );
		$mail['html'] = '<p>Contact form submission from '.$sitename.'</p>';
		foreach($rsvp as $key => $item) {
			if($is_order && (strpos($key,$is_order) !== false) && (strpos($item,':') !== false)) {
				$purchase = explode(':',$item);
				$purchase[1] = trim($purchase[1]);
				$purchase[2] = $email_to;
				$purchase_code = 'rsvp_purchase_'.time();
				set_transient($purchase_code,$purchase,HOUR_IN_SECONDS);
			}
			$label = ucfirst(str_replace('_',' ',$key));		
			$mail['html'] .= sprintf("\n<p><label>%s:</label> %s</p>",$label,sanitize_text_field($item));
		}
		if($post_id && !empty($purchase_code)) {
			$purchase_link = add_query_arg(array('purchase_code'=>$purchase_code,'rsvp_id'=>$id,'gateway'=>$gateway),get_permalink($post_id));
			return new WP_REST_Response(array('sending'=>$id,'purchase_link'=>$purchase_link,'gateway'=>$gateway), 200 );
		}
		if(!empty($postdata['sale_item_amount']) && !empty($postdata['sale_item_count'])) {
			$purchase['item_name'] = sanitize_text_field($postdata['sale_item_name']);
			$purchase['item_amount'] = floatval($postdata['sale_item_amount']);
			$purchase['item_count'] = intval($postdata['sale_item_count']);
			$purchase['total'] = $purchase['item_amount'] * $purchase['item_count'];
			$purchase['currency'] = (empty($rsvp_options['currency'])) ? 'USD' : $rsvp_options['currency'];
			$purchase['is_gift_certificate'] = empty($rsvp['is_gift_certificate']) ? 0 : 1;
			$purchase_code = 'rsvp_purchase_'.time();
			set_transient($purchase_code,$purchase,HOUR_IN_SECONDS);
			$purchase_link = add_query_arg(array('purchase_code'=>$purchase_code,'rsvp_id'=>$id,'gateway'=>$gateway),get_permalink($post_id));
			return new WP_REST_Response(array('sending'=>$id,'purchase_link'=>$purchase_link,'gateway'=>$gateway), 200 );
		}
		$mail['html'] .= '<p>'.nl2br($note).'</p>';
		$mail['from'] = $rsvp['email'];
		$mail['fromname'] = $rsvp['first'].' '.$rsvp['last'].' (Contact Form)';
		$mail['subject'] = '['.$prefix.'] '.$rsvp['subject'].' ('.$_SERVER['SERVER_NAME'].')';
		$recipients = explode(",",$email_to);
		foreach($recipients as $recipient) {
			$mail['to'] = trim($recipient);
			rsvpmailer($mail);
		}
		$response = $postdata;
	return new WP_REST_Response(array('sending'=>$id,'mail'=>$mail,'attributes'=>$attributes,'unique_id'=>$unique_id), 200 );
	}//end handle
}//end class

class RSVP_Default_Diff extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'default_diff';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
		global $rsvp_options;
		$future = rsvpmaker_get_future_events();
		$templates = rsvpmaker_get_templates();
		$diff = array('form'=>[],'confirmation'=>[]);
		foreach($templates as $event) {
			$confirmation = get_post_meta($event->ID,'_rsvp_confirm',true);
			$form = get_post_meta($event->ID,'_rsvp_form',true);
			if(!empty($form) && $form != $rsvp_options['rsvp_form'])
				$diff['form'][] = array('event_id'=>$event->ID,'title'=>$event->post_title.' (Template)','document_id'=>$form);
			if(!empty($confirmation) && $confirmation != $rsvp_options['rsvp_confirm'])
				$diff['confirmation'][] = array('event_id'=>$event->ID,'title'=>$event->post_title.' (Template)','document_id'=>$confirmation);
		}
		foreach($future as $event) {
			$confirmation = get_post_meta($event->ID,'_rsvp_confirm',true);
			$form = get_post_meta($event->ID,'_rsvp_form',true);
			$date = rsvpmaker_date($rsvp_options['short_date'],$event->ts_start,$event->timezone);
			if(!empty($form) && $form != $rsvp_options['rsvp_form'])
				$diff['form'][] = array('event_id'=>$event->ID,'title'=>$event->post_title.' ('.$date.')','document_id'=>$form);
			if(!empty($confirmation) && $confirmation != $rsvp_options['rsvp_confirm'])
				$diff['confirmation'][] = array('event_id'=>$event->ID,'title'=>$event->post_title.' ('.$date.')','document_id'=>$confirmation);
		}
	return new WP_REST_Response($diff, 200 );
	}//end handle
}//end class

class RSVP_QR_Code extends WP_REST_Controller {

	public function register_routes() {

		$namespace = 'rsvpmaker/v1';
		$path      = 'qr';

		register_rest_route(
			$namespace,
			'/' . $path,
			array(

				array(

					'methods'             => array('POST','GET'),

					'callback'            => array( $this, 'get_items' ),

					'permission_callback' => array( $this, 'get_items_permissions_check' ),

				),

			)
		);
	}

	public function get_items_permissions_check( $request ) {
		return true;
	}

	public function get_items( $request ) {
		global $post;
		$attributes = $_GET;
		$attributes['html'] = false;
		$post = get_post($attributes['post_id']);
		$qr['image'] = rsvpmaker_qr($attributes);
	return new WP_REST_Response($qr, 200 );
	}//end handle
}//end class

add_action('rest_api_init',
	function () {
		$rsvpmaker_sked_controller = new RSVPMaker_Sked_Controller();
		$rsvpmaker_sked_controller->register_routes();
		$rsvpmaker_by_type_controller = new RSVPMaker_By_Type_Controller();
		$rsvpmaker_by_type_controller->register_routes();
		$rsvpmaker_listing_controller = new RSVPMaker_Listing_Controller();
		$rsvpmaker_listing_controller->register_routes();
		$rsvpmaker_types_controller = new RSVPMaker_Types_Controller();
		$rsvpmaker_types_controller->register_routes();
		$rsvpmaker_authors_controller = new RSVPMaker_Authors_Controller();
		$rsvpmaker_authors_controller->register_routes();
		$rsvpmaker_guestlist_controller = new RSVPMaker_GuestList_Controller();
		$rsvpmaker_guestlist_controller->register_routes();
		$rsvpmaker_meta_controller = new RSVPMaker_ClearDateCache();
		$rsvpmaker_meta_controller->register_routes();
		$stripesuccess = new RSVPMaker_StripeSuccess_Controller();
		$stripesuccess->register_routes();
		$rsvpexp = new RSVP_Export();
		$rsvpexp->register_routes();
		$rsvpimp = new RSVP_RunImport();
		$rsvpimp->register_routes();
		$signed_up = new RSVPMaker_Signed_Up();
		$signed_up->register_routes();
		$email_lookup = new RSVPMaker_Email_Lookup();
		$email_lookup->register_routes();
		$rsvp_submit = new RSVPMaker_RSVP_Submit();
		$rsvp_submit->register_routes();
		$sharedt = new RSVPMaker_Shared_Template();
		$sharedt->register_routes();
		$setup = new RSVPMaker_Setup();
		$setup->register_routes();
		$et = new RSVPMaker_Email_Templates();
		$et->register_routes();
		$nt = new RSVPMaker_Notification_Templates();
		$nt->register_routes();
		$deet = new RSVPMaker_Details();
		$deet->register_routes();
		$tz = new RSVPMaker_Time_And_Zone();
		$tz->register_routes();
		$tzevents = new RSVPMaker_Events_with_Timezone();
		$tzevents->register_routes();
		$flux = new RSVPMaker_Flux_Capacitor();
		$flux->register_routes();
		$daily = new RSVPMaker_Daily();
		$daily->register_routes();
		$preview = new RSVPMaker_Preview();
		$preview->register_routes();
		$pc = new RSVPMaker_PorC();
		$pc->register_routes();
		$conf = new RSVPMaker_Confirmation_Code();
		$conf->register_routes();
		$pi = new PostmarkIncoming();
		$pi->register_routes();
		$confmemb = new RSVPMaker_Confirm_Email_Membership();
		$confmemb->register_routes();
		$rsignup = new RSVPMail_Remote_Signup();
		$rsignup->register_routes();
		$flex = new RSVPMaker_Flex_Form();
		$flex->register_routes();
		$form = new RSVPMaker_Form();
		$form->register_routes();
		$ropts = new RSVP_Options_Json();
		$ropts->register_routes();
		$d = new RSVP_Event_Date();
		$d->register_routes();
		$rconf = new RSVP_Confirm_Remind();
		$rconf->register_routes();
		$pricing = new RSVP_Pricing();
		$pricing->register_routes();
		$proj = new RSVP_Template_Projected();
		$proj->register_routes();
		$excerpt = new RSVP_Editor_Loop_Excerpt();
		$excerpt->register_routes();
		$calendar = new RSVP_Calendar();
		$calendar->register_routes();
		$preview = new RSVP_Preview();
		$preview->register_routes();
		$dateblock = new RSVP_Date_Block();
		$dateblock->register_routes();
		$date_element = new RSVP_Date_Element();
		$date_element->register_routes();
		$titledate = new RSVP_Title_Date();
		$titledate->register_routes();
		$report = new RSVP_Report_API();
		$report->register_routes();
		$pppaid = new RSVP_PayPalPaid();
		$pppaid->register_routes();
		$pphook = new RSVP_PayPalWebHook();
		$pphook->register_routes();
		$copy = new RSVP_CopyDefaults();
		$copy->register_routes();
		$contact = new RSVP_Contact_Form();
		$contact->register_routes();
		$chimplist = new RSVP_Chimp_Lists();
		$chimplist->register_routes();
		$default_diff = new RSVP_Default_Diff();
		$default_diff->register_routes();
		$qr = new RSVP_QR_Code();
		$qr->register_routes();
	}
);
