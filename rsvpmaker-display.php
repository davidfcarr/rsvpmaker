<?php
if ( ! wp_is_json_request() ) {

	add_shortcode( 'rsvpautorenew_test', 'rsvpautorenew_test' );

	add_shortcode( 'rsvpmaker_embed_form', 'rsvpmaker_form' );

	add_shortcode( 'rsvpmaker_form', 'rsvpmaker_form' );

	add_shortcode( 'event_listing', 'rsvpmaker_event_listing' );

	add_shortcode( 'rsvpmaker_upcoming', 'rsvpmaker_upcoming' );

	add_shortcode( 'rsvpmaker_calendar', 'rsvpmaker_calendar' );

	add_shortcode( 'rsvpmaker_timed', 'rsvpmaker_timed' );

	add_shortcode( 'rsvpmaker_looking_ahead', 'rsvpmaker_looking_ahead' );

	add_shortcode( 'ylchat', 'rsvpmaker_ylchat' );

	add_shortcode( 'rsvpmaker_next', 'rsvpmaker_next' );

	add_shortcode( 'rsvpmaker_one', 'rsvpmaker_one' );

	add_shortcode( 'rsvpdateblock', 'rsvpdateblock' );

	add_shortcode( 'rsvpmaker_daily_schedule', 'rsvpmaker_daily_schedule' );

	add_shortcode( 'rsvpmaker_email_content', 'rsvpmaker_email_content' );

	add_shortcode( 'rsvpmaker_upcoming_email', 'rsvpmaker_upcoming_email' );

	add_shortcode( 'rsvpmaker_recent_blog_posts', 'rsvpmaker_recent_blog_posts' );

	add_shortcode( 'rsvpcount', 'rsvpcount' );

	add_shortcode( 'embed_dateblock', 'rsvpmaker_embed_dateblock' );

	add_shortcode( 'rsvp_report_shortcode', 'rsvp_report_shortcode' );

	add_shortcode( 'rsvpguests', 'rsvpguests' );

	add_shortcode( 'rsvpprofiletable', 'rsvpprofiletable' );

	add_shortcode( 'rsvpnote', 'rsvpnote' );

	add_shortcode( 'rsvpfield', 'rsvpfield' );

	add_shortcode( 'rsvpmaker_formchimp', 'rsvpmaker_formchimp' );// add me to your email list checkbox for form

	add_shortcode( 'rsvpmaker_stripe_checkout', 'rsvpmaker_stripe_checkout' );

	add_shortcode( 'RSVPMaker_chimpshort', 'RSVPMaker_chimpshort' );

	// primarily used in email confirmation messages etc.

	add_shortcode( 'rsvptitle', 'rsvptitle_shortcode' );

	add_shortcode( 'rsvpdate', 'rsvpdate_shortcode' );

	add_shortcode( 'datetime', 'rsvpdatetime_shortcode' );

	add_shortcode( 'event_title_link', 'rsvpmaker_event_title_link' );

}

add_filter( 'the_content', 'rsvpmaker_event_content', 5 );

//rsvpmaker_event_content_anchor
add_filter( 'the_content', function ( $content ) {

	global $post;

	if ( ! is_single() || (( $post->post_type != 'rsvpmaker' ) && ( $post->post_type != 'rsvpmaker_template' )) ) {

		return $content;
	}

	return '<div id="rsvpmaker_top"></div>' . $content;

}, 50 );

//event_js
add_filter( 'the_content', function ( $content ) {

	global $post;

	if ( rsvpmaker_is_email_context() ) {

		return $content;
	}

	if ( ! is_single() ) {

		return $content;
	}

	if ( ! strpos( $content, 'id="rsvpform"' ) ) {

		return $content;
	}

	if ( $post->post_type != 'rsvpmaker' ) {

		return $content;
	}

	return $content . rsvp_form_jquery();

}
, 15 );
function rsvp_url_date_query( $direction = '' ) {

	$date = '';

	$date .= empty($_GET['cy']) ? date('Y') : (int) $_GET['cy'];

	$cm = ( empty( $_GET['cm'] ) ) ? date('m') : (int) $_GET['cm'];

	$date .= ( $cm < 10 ) ? '-0' . $cm : '-' . $cm;

	if ( isset( $_GET['cd'] ) ) {

		$cd = (int) $_GET['cd'];

		$date .= ( $cd < 10 ) ? '-0' . $cd : '-' . $cd;

	} elseif ( $direction == 'past' ) {

		$date .= '-31';

	} else {
		$date .= '-01';
	}

	return $date;

}
function rsvpmaker_event_listing( $atts = array() ) {

	global $rsvp_options;

	$skipfirst = false;
	if ( isset( $atts['skipfirst'] ) ) {
		$skipfirst = ! empty( $atts['skipfirst'] ) && 'false' !== $atts['skipfirst'] && '0' !== $atts['skipfirst'];
	}

	$rsvp_only = false;
	if ( isset( $atts['rsvp_only'] ) ) {
		$rsvp_only = ! empty( $atts['rsvp_only'] ) && 'false' !== $atts['rsvp_only'] && '0' !== $atts['rsvp_only'];
	}

	if ( isset( $atts['limit'] ) ) {
		$atts['posts_per_page'] = $atts['limit'];
	}

	if ( isset( $atts['posts_per_page'] ) && ! isset( $atts['limit'] ) ) {
		$atts['limit'] = $atts['posts_per_page'];
	}

	if ( $rsvp_only ) {
		$atts['meta_key']   = '_rsvp_on';
		$atts['meta_value'] = 1;
	}

	$events = rsvpmaker_upcoming_data( $atts );

	if ( $skipfirst && is_array( $events ) && ! empty( $events ) ) {
		array_shift( $events );
	}

	$date_format = ( isset( $atts['date_format'] ) ) ? $atts['date_format'] : $rsvp_options['long_date'];

	if ( ! empty( $atts['time'] ) ) {

		$date_format .= ' ' . $rsvp_options['time_format'];
	}

	$listings = '';

	if ( is_array( $events ) ) {

		foreach ( $events as $event ) {
			$t = ( $event->ts_start ) ? (int) $event->ts_start : rsvpmaker_strtotime( $event->datetime );
			$dateline = rsvpmaker_date( $date_format, $t ); // rsvpmaker_long_date($event->ID, isset($atts['time']), false);
			$link = (isset($atts['server'])) ? '#' : get_permalink( $event->ID );
			$listings .= sprintf( '<li><a href="%s">%s</a> %s', esc_url_raw( $link),  esc_html( strip_tags($event->post_title)  ), $dateline );
			if ( ! empty( $atts['featured_image'] ) && has_post_thumbnail( $event->ID ) ) {
				$listings .= '<div class="rsvpmaker-featured-image">';
				$listings .= get_the_post_thumbnail( $event->ID, $atts['featured_image'] );
				$listings .= '</div>';
			}
			$listings .= '</li>' . "\n";
		}
	}

	if ( ! empty( $atts['limit'] ) && ! empty( $rsvp_options['eventpage'] ) ) {

		$listings .= '<li><a href="' . esc_url( $rsvp_options['eventpage'] ) . '">' .  esc_html__( 'Go to Events Page', 'rsvpmaker' ) . '</a></li>';
	}

	if ( ! empty( $atts['title'] ) ) {

		$listings = '<p><strong>' .  esc_html( $atts['title'] ) . "</strong></p>\n<ul id=\"eventheadlines\">\n$listings</ul>\n";

	} else {
		$listings = "<ul id=\"eventheadlines\">\n$listings</ul>\n";
	}

	if ( isset( $_GET['debug'] ) ) {

		$listings .= '<pre>' . var_export( $events, true ) . '</pre>';
	}

	return $listings;

}

if(!is_admin() && ! wp_is_json_request() ) {
add_filter('posts_fields','rsvpmaker_select',99,2);
add_filter('posts_distinct','rsvpmaker_distinct',99,2);
add_filter('posts_join','rsvpmaker_join',99,2);
add_filter('posts_where','rsvpmaker_where',99,2);
add_filter('posts_orderby','rsvpmaker_orderby',99,2);
}

function rsvpmaker_select( $select, $query = null ) {
	if(!is_rsvpmaker_query($query))
		return $select;
	global $wpdb;

	$select .= ", ID as postID, rsvpdates.date, rsvpdates.enddate, rsvpdates.ts_start, rsvpdates.ts_end, rsvpdates.timezone, rsvpdates.display_type";
	return $select;

}

function is_rsvpmaker_query($query) {
	return ( ((!is_admin()) && strpos($_SERVER['REQUEST_URI'],'post_type=rsvpmaker') && !strpos($_SERVER['REQUEST_URI'],'template')  && !strpos($_SERVER['REQUEST_URI'],'form')) || (strpos($_SERVER["REQUEST_URI"],'wp-json/') && strpos($_SERVER["REQUEST_URI"],'/rsvpmaker')) || (!empty($query->query['post_type']) && $query->query['post_type'] == 'rsvpmaker') || (isset($query->tax_query) && in_array('rsvpmaker-type',$query->tax_query->queries)) );
}

function rsvpmaker_join( $join, $query = null ) {
	if( is_rsvpmaker_query($query) )
	{
		global $wpdb;
		if ( strpos( $join, 'rsvpdates' ) ) {
			return $join; // don't add twice
		}
		$join .= ' LEFT JOIN '.$wpdb->prefix."rsvpmaker_event rsvpdates ON rsvpdates.event = $wpdb->posts.ID ";	
	}
	return $join;
}

function rsvpmaker_groupby( $groupby, $query = null) {
	if(!is_rsvpmaker_query($query))
		return $groupby;

	global $wpdb;

	return " $wpdb->posts.ID ";
}
function rsvpmaker_distinct( $distinct, $query = null ) {
	if(!is_rsvpmaker_query($query))
		return $distinct;

	return 'DISTINCT';

}

function rsvpmaker_where( $where, $query = null ) {
	global $rsvpmaker_atts, $startday, $datelimit, $wpdb;
	if(strpos($where,'ID') || strpos($where,'post_name'))//request for single event
		return $where;
	if(!is_rsvpmaker_query($query))
		return $where;

	if ( (isset($_GET["rsvpsort"]) && 'past' == $_GET["rsvpsort"]) || (isset( $rsvpmaker_atts['past'] ) && $rsvpmaker_atts['past']) || (!empty($query->query_vars['eventOrder']) && $query->query_vars['eventOrder'] == 'past') )
		return rsvpmaker_where_past($where);
	if ( isset( $rsvpmaker_atts['afternow'] ) && $rsvpmaker_atts['afternow'] )
		return rsvpmaker_where_afternow($where);		

	if ( isset( $_REQUEST['cm'] ) ) {

		$date = rsvp_url_date_query();
		$expire_after_end = ! empty( $query->query_vars['expireAfterEnd'] ) || ( isset( $rsvpmaker_atts['expireAfterEnd'] ) && $rsvpmaker_atts['expireAfterEnd'] );

		if ( $expire_after_end ) {
			$now_ts = current_time('timestamp');
			$where .= " AND rsvpdates.ts_end > $now_ts ";
		} else {
			$where .= $wpdb->prepare(" AND ( ( rsvpdates.date >= %s ) OR ( rsvpdates.enddate >= %s ))", $date, $date);
		}

		if ( ! empty( $datelimit ) ) {

			$where .= $wpdb->prepare(" AND rsvpdates.date < DATE_ADD(%s,INTERVAL $datelimit) ", $date);
		}

		return $where;

	} elseif ( isset( $startday ) && $startday ) {

		$t = rsvpmaker_strtotime( $startday );

		$d = rsvpmaker_date( 'Y-m-d', $t );

		 $where .= $wpdb->prepare(" AND rsvpdates.enddate > %s ", $d);

		if ( ! empty( $datelimit ) ) {

			$where .= $wpdb->prepare(" AND ( (rsvpdates.date < DATE_ADD(%s,INTERVAL $datelimit) OR (rsvpdates.enddate < DATE_ADD(%s,INTERVAL $datelimit) ) ", $d, $d);
		}

		 return $where;

	} elseif ( isset( $_GET['startdate'] ) ) {

		$d = sanitize_text_field( $_GET['startdate'] );
		$expire_after_end = ! empty( $query->query_vars['expireAfterEnd'] ) || ( isset( $rsvpmaker_atts['expireAfterEnd'] ) && $rsvpmaker_atts['expireAfterEnd'] );

		if ( $expire_after_end ) {
			$now_ts = current_time('timestamp');
			$where .= " AND rsvpdates.ts_end > $now_ts ";
		} else {
			$where .= $wpdb->prepare(" AND ( (rsvpdates.date > %s) OR (rsvpdates.enddate > %s) ) ", $d, $d);
		}

		if ( ! empty( $datelimit ) ) {

			$where .= $wpdb->prepare(" AND ( ( rsvpdates.date < DATE_ADD(%s,INTERVAL $datelimit) OR ( rsvpdates.enddate < DATE_ADD(%s,INTERVAL $datelimit)) ) ", $d, $d);
		}

		return $where;

	} 
	else {
		$curdate = rsvpmaker_date('Y-m-d');
		$expire_after_end = ! empty( $query->query_vars['expireAfterEnd'] ) || ( isset( $rsvpmaker_atts['expireAfterEnd'] ) && $rsvpmaker_atts['expireAfterEnd'] );

		if ( $expire_after_end ) {
			// Only show events where the end time (as a Unix timestamp) is in the future
			$now_ts = current_time('timestamp');
			$where .= " AND rsvpdates.ts_end > $now_ts ";
		} else {
			// Show events where either start or end date is in the future (default behavior)
			$where .= $wpdb->prepare(" AND ( ( rsvpdates.date > %s OR rsvpdates.enddate > %s ) )", $curdate, $curdate);
		}

		if ( ! empty( $datelimit ) ) {

			$where .= $wpdb->prepare(" AND ( ( rsvpdates.date < DATE_ADD(%s,INTERVAL $datelimit)) OR ( rsvpdates.enddate < DATE_ADD(%s,INTERVAL $datelimit)) ) ", $curdate, $curdate);
		}
		return $where;

	}

}

function rsvpmaker_where_afternow( $where ) {

	global $offset_hours;

	$startfrom = ( ! empty( $offset_hours ) ) ? ' DATE_SUB("' . rsvpmaker_get_sql_now() . '", INTERVAL ' . $offset_hours . ' HOUR) ' : '"' . rsvpmaker_get_sql_now() . '"';

	$where .= " AND ( ( rsvpdates.date > $startfrom OR rsvpdates.enddate > $startfrom ) )";

	return $where;

}
function rsvpmaker_orderby( $orderby, $query = NULL ) {
	if(!is_rsvpmaker_query($query))
		return $orderby;
	global $rsvpmaker_atts;
	$order = (!empty($rsvpmaker_atts['past']) || (isset($_GET["rsvpsort"]) && 'past' == $_GET["rsvpsort"]) || (!empty($query->query_vars['eventOrder']) && $query->query_vars['eventOrder'] == 'past') ) ? 'DESC' : 'ASC';
	return ' rsvpdates.date '.$order;
}

// if listing past dates

function rsvpmaker_where_past( $where ) {
	global $startday;

	if ( isset( $_REQUEST['cm'] ) ) {

		$date = rsvp_url_date_query( 'past' );

		return $where . " AND rsvpdates.date < '" . $date . "'";

	} elseif ( isset( $startday ) && $startday ) {

		$t = rsvpmaker_strtotime( $startday );

		$d = rsvpmaker_date( 'Y-m-d', $t );

		return $where . " AND rsvpdates.date < '$d'";

	} elseif ( isset( $_GET['startday'] ) ) {

		$t = rsvpmaker_strtotime( sanitize_text_field($_GET['startday']) );

		$d = date( 'Y-m-d', $t );

		return $where . " AND rsvpdates.date < '$d'";

	} else {
		return $where . ' AND rsvpdates.date < CURDATE( )';
	}
}

function rsvpmaker_orderby_past( $orderby ) {

	return ' rsvpdates.date DESC';

}

/* rest queries from editor */
function rsvpmaker_custom_query_params( $args, $request ) {
	$order = $request->get_param('eventOrder');
	if ( ! empty( $order ) ) {
		$args['eventOrder'] = $order;
	}

	$exclude_type = $request->get_param('excludeType');
	if ( ! empty( $exclude_type ) ) {
		$args['excludeType'] = sanitize_text_field( $exclude_type );
	}

	$expire_after_end = $request->get_param('expireAfterEnd');
	$expire_after_end_enabled = ! empty( $expire_after_end ) && 'false' !== $expire_after_end && '0' !== $expire_after_end;
	if ( $expire_after_end_enabled ) {
		$args['expireAfterEnd'] = true;
	}

	$rsvp_only = $request->get_param('rsvp_only');
	$rsvp_only_enabled = ! empty( $rsvp_only ) && 'false' !== $rsvp_only && '0' !== $rsvp_only;
	if ( $rsvp_only_enabled ) {
		$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta_query[] = array(
			'key'   => '_rsvp_on',
			'value' => 1,
		);
		$args['meta_query'] = $meta_query;
	}

	return $args;
}
add_filter( 'rest_rsvpmaker_query', 'rsvpmaker_custom_query_params', 10, 2 );

function rsvpmaker_upcoming_query( $atts = array() ) {

	global $wpdb, $dataloop, $rsvpmaker_upcoming_loop, $rsvpmaker_atts;
	$rsvpmaker_atts = $atts;
	$rsvpmaker_upcoming_loop = true;

	if ( isset( $_GET['debug_query'] ) ) {

		add_filter( 'posts_request', 'rsvpmaker_examine_query' );
	}

	if ( isset( $atts['startday'] ) ) {

		$startday = $atts['startday'];
	}

	$limit = isset( $atts['limit'] ) ? $atts['limit'] : 20;

	if ( isset( $atts['posts_per_page'] ) ) {

		$limit = $atts['posts_per_page'];
	}

	if ( isset( $atts['days'] ) ) {

		$datelimit = $atts['days'] . ' DAY';

	} else {
		$datelimit = '180 DAY';
	}

	$paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;

	$queryarg = array(
		'post_type'   => 'rsvpmaker',
		'post_status' => 'publish',
		'paged'       => $paged,
	);

	if ( ! empty( $atts['author'] ) ) {

		$queryarg['author'] = $atts['author'];
	}

	if ( ! empty( $atts['post_status'] ) ) {

		$queryarg['post_status'] = $atts['post_status'];
	}

	if ( isset( $atts['one'] ) && ! empty( $atts['one'] ) ) {

		$queryarg['posts_per_page'] = 1;

		if ( is_numeric( $atts['one'] ) ) {

			$queryarg['p'] = $atts['one'];
		}

		elseif ( $atts['one'] != 'next' ) {

			$queryarg['name'] = $atts['one'];
		}

	}

	if ( isset( $atts['type'] ) ) {

		$queryarg['rsvpmaker-type'] = $atts['type'];
	}

	if ( $limit ) {

		$queryarg['posts_per_page'] = $limit;
	}

	if ( ! empty( $atts['post_id'] ) && is_numeric( $atts['post_id'] ) ) {

		$queryarg['p'] = $atts['post_id'];

		$dataloop = true;// prevents more events link from being displayed

	}

	if ( isset( $atts['meta_key'] ) ) {
		$queryarg['meta_key'] = $atts['meta_key'];
	}

	if ( isset( $atts['meta_value'] ) ) {
		$queryarg['meta_value'] = $atts['meta_value'];
	}

	if ( isset( $_GET['debug'] ) ) {

		$wpdb->show_errors();
	}

	add_filter('posts_fields', 'rsvpmaker_select',99, 2 );
	add_filter('posts_join', 'rsvpmaker_join',99, 2 );
	add_filter('posts_groupby', 'rsvpmaker_groupby',99, 2 );	
	add_filter('posts_where', 'rsvpmaker_where',99, 2 );
	add_filter('posts_orderby', 'rsvpmaker_orderby',99, 2 );						
	$wp_query = new WP_Query( $queryarg );

	return $wp_query;
}



function rsvpmaker_upcoming( $atts = array() ) {
	$no_events = ( isset( $atts['no_events'] ) ) ? $atts['no_events'] : 'No events currently listed.';

	if ( isset( $atts['calendar'] ) && ( $atts['calendar'] == 2 ) ) {

		return rsvpmaker_calendar( $atts );
	}

	$rsvp_only = false;
	if ( isset( $atts['rsvp_only'] ) ) {
		$rsvp_only = ! empty( $atts['rsvp_only'] ) && 'false' !== $atts['rsvp_only'] && '0' !== $atts['rsvp_only'];
	}

	if ( $rsvp_only ) {
		$atts['meta_key']   = '_rsvp_on';
		$atts['meta_value'] = 1;
	}

	global $post;

	if ( ! empty( $post->post_type ) && ( $post->post_type == 'rsvpmaker' ) ) {

		// no infinite loops, please

		return 'The events listing cannot be displayed inside an individual event';

	}

	$post_backup = $post;

	global $wp_query, $wpdb, $showbutton, $startday, $rsvp_options, $datelimit, $last_time, $dataloop, $email_context;

	$last_time = time();

	$listings = '';

	$showbutton = true;

	$format = ( empty( $atts['format'] ) ) ? '' : $atts['format'];

	if ( ! empty( $atts['excerpt'] ) ) {

		$format = 'excerpt';
	}

	if ( $email_context && ( ( $format == 'form' ) || $format == 'with_form' ) ) {

		$format = 'button';
	}

	$backup = $wp_query;

	$wp_query = rsvpmaker_upcoming_query( $atts );

	ob_start();

	if ( isset( $_GET['dctest'] ) ) {

		print_r( $atts );

		echo  esc_html($querystring);

	}

	if ( isset( $atts['demo'] ) ) {

		$demo = "<div><strong>Shortcode:</strong></div>\n<code>[rsvpmaker_upcoming";

		if ( is_array( $atts ) ) {

			foreach ( $atts as $name => $value ) {

				if ( $name == 'demo' ) {

					continue;
				}

				$demo .= ' ' . $name . '="' . $value . '"';

			}
		}

		$demo .= "]</code>\n";

		$demo .= "<div><strong>Output:</strong></div>\n";

		echo wp_kses($demo, dcarr_kses_form());

	}

	echo '<div class="rsvpmaker_upcoming">';

	if ( have_posts() ) {

		global $events_displayed;

		while ( have_posts() ) :
			the_post();

			if ( ! empty( $atts['exclude_type'] ) ) {

				$termscheck = array();

				$terms = get_the_terms( $post->ID, 'rsvpmaker-type' );

				if ( $terms ) {

					foreach ( $terms as $term ) {

						$termscheck[] = $term->slug;

					}
				}

				if ( in_array( $atts['exclude_type'], $termscheck ) ) {
					continue;
				}
			}

			$events_displayed[] = $post->ID;

			if ( $format == 'compact' ) {

				echo wp_kses( rsvpmaker_compact_format( $post ), dcarr_kses_form() );

				continue;

			} elseif ( $format == 'compact_form' ) {

				$atts['show_form'] = 1;

				echo wp_kses( rsvpmaker_compact_format( $post, $atts ), dcarr_kses_form() );

			} elseif ( $format == 'form' ) {

				// form only

				echo wp_kses( rsvpmaker_form( $post ), dcarr_kses_form() );

				continue;

			} elseif ( $format == 'button_only' ) {

				echo wp_kses( get_rsvp_link( $post->ID ), dcarr_kses_form() );

				continue;

			} elseif ( $format == 'embed_dateblock' ) {

				echo wp_kses( rsvpmaker_embed_dateblock( $atts ), dcarr_kses_form() );

				continue;

			}

			?>
<div id="rsvpmaker-<?php the_ID(); ?>" <?php post_class(); ?> itemscope itemtype="http://schema.org/Event" >  

<h1 class="rsvpmaker-entry-title"><a class="rsvpmaker-entry-title-link" href="<?php the_permalink(); ?>"  itemprop="url"><span itemprop="name"><?php the_title(); ?></span></a></h1>
<?php
if(!empty($atts['featured_image']) && has_post_thumbnail()) {
	echo '<div class="rsvpmaker-featured-image">';
	the_post_thumbnail($atts['featured_image']);
	echo '</div>';
}
?>
<div class="rsvpmaker-entry-content">

			<?php

			if ( $format == 'excerpt' ) {

				echo wp_kses( rsvpmaker_excerpt( $post ), dcarr_kses_form() );

			} elseif ( $format == 'with_form' ) {

				echo wp_kses( rsvpmaker_form( $post, do_blocks( '<!-- wp:rsvpmaker/rsvpdateblock /-->'. $post->post_content ) ), dcarr_kses_form() );

			} 
			elseif ( $format == 'headline_date_button' ) {

				echo wp_kses( rsvpmaker_excerpt( $post, false ), dcarr_kses_form() );

			}
			else {
				the_content();
			}
			?>
</div><!-- .entry-content -->
			<?php

			if ( ! isset( $atts['hideauthor'] ) || ! $atts['hideauthor'] ) {

				$authorlink = sprintf(
					'<span class="author vcard"><a class="url fn n" href="%1$s" title="%2$s">%3$s</a></span>',
					get_author_posts_url( get_the_author_meta( 'ID' ) ),
					/* translators: placeholder = author name */

					sprintf( esc_attr__( 'View all posts by %s', 'rsvpmaker' ), get_the_author() ),
					get_the_author()
				);

				?>

<div class="event_author">
				<?php
				 esc_html_e( 'Posted by', 'rsvpmaker' );
	echo " " . wp_kses_post( $authorlink ) . " on ";
				?>
<span class="rsvpupdated" datetime="<?php the_modified_date( 'c' ); ?>"><?php the_modified_date(); ?></span></div>

					<?php

			}

			?>

</div>

			<?php

			if ( current_user_can( 'edit_post', $post->ID ) && ! rsvpmaker_is_email_context() && !wp_is_json_request() ) {

				echo '<p><a href="' . esc_url( admin_url( 'post.php?action=edit&post=' . (int) $post->ID ) ) . '">Edit</a></p>';

			}

	endwhile;

		?>

<p>
		<?php

	}//end has_posts

	echo '</div><!-- end rsvpmaker_upcoming -->';

	$wp_query = $backup;

	wp_reset_postdata();

	$post = $post_backup;

	if ( ( isset( $atts['calendar'] ) && $atts['calendar'] ) || ( isset( $atts['format'] ) && ( $atts['format'] == 'calendar' ) ) ) {

		if ( ! ( isset( $atts['one'] ) && $atts['one'] ) ) {

			$listings = rsvpmaker_calendar( $atts );
		}
	}

	$listings .= ob_get_clean();

	if ( rsvpmaker_is_email_context() ) {

		$listings = str_replace( '>Edit<', '><', $listings ); // todo preg replace

		$listings = str_replace( '><a', '> <a', $listings ); // todo preg replace

	}

	return $listings;
}

// get all of the dates for the month

function rsvpmaker_calendar_where( $where ) {
	global $post;

	$parts = explode( 'AND ( ( rsvpdates.date', $where );
	$where = $parts[0];

	global $startday;

	if ( isset( $_REQUEST['cm'] ) ) {

		$d = "'" . rsvp_url_date_query() . "'";

	} 
	else {
		$d = "'" . rsvpmaker_date( 'Y-m' ) . "-01'";
	}

	// $d = ' CURDATE() '; AND post_status=\'publish\' AND post_type=\'rsvpmaker\' 
	$where .= ' AND enddate > ' . $d . ' AND enddate < DATE_ADD(' . $d . ', INTERVAL 5 WEEK) ';
	return $where;

}
function rsvpmaker_calendar_clear( $g ) {

	return '';

}
function rsvpmaker_item_class( $post_id, $post_title ) {

	$tp = preg_split( '/[^A-Za-z]{1,5}/', $post_title );

	$tp = array_slice( $tp, 0, 4 );

	$class = implode( '_', $tp );

	$tax_terms = wp_get_post_terms( $post_id, 'rsvpmaker-type' );

	if ( is_array( $tax_terms ) ) {
		foreach ( $tax_terms as $tax_term ) {
			$class .= ' ' . preg_replace( '/[^A-Za-z]{1,5}/', '_', $tax_term->name );
		}
	}

	return $class;
}

function rsvpmaker_calendar( $atts = array() ) {

	if (empty($atts['calendar_block']) && ( is_admin() || wp_is_json_request() )) {
		return;
	}

	global $post;

	$post_backup = $post;

	global $wp_query;

	global $wpdb;

	global $showbutton;

	global $startday;

	global $rsvp_options;
	$atts['itembg'] = (empty($atts['itembg'])) ? '#00000' : $atts['itembg'];
	$atts['itemcolor'] = (empty($atts['itemcolor'])) ? '#FFFFFF' : $atts['itemcolor'];
	$atts['itemfontsize'] = (empty($atts['itemfontsize'])) ? 'x-small' : $atts['itemfontsize'];

	$default_itembg = sanitize_hex_color( $atts['itembg'] );
	if ( empty( $default_itembg ) ) {
		$default_itembg = '#000000';
	}

	$default_itemcolor = sanitize_hex_color( $atts['itemcolor'] );
	if ( empty( $default_itemcolor ) ) {
		$default_itemcolor = '#FFFFFF';
	}

	$type_color_map = array();
	if ( ! empty( $atts['event_type_colors'] ) ) {
		$raw_type_colors = $atts['event_type_colors'];

		if ( is_string( $raw_type_colors ) ) {
			$decoded_type_colors = json_decode( wp_unslash( $raw_type_colors ), true );
			if ( is_array( $decoded_type_colors ) ) {
				$raw_type_colors = $decoded_type_colors;
			}
		}

		if ( is_array( $raw_type_colors ) ) {
			foreach ( $raw_type_colors as $type_slug => $type_color ) {
				$clean_slug = sanitize_title( $type_slug );
				$clean_color = sanitize_hex_color( $type_color );

				if ( ! empty( $clean_slug ) && ! empty( $clean_color ) ) {
					$type_color_map[ $clean_slug ] = $clean_color;
				}
			}
		}
	}

	$date_format = ( isset( $atts['date_format'] ) ) ? $atts['date_format'] : $rsvp_options['short_date'];
	$debug = '';

	if ( isset( $atts['startday'] ) ) {

		$startday = $atts['startday'];
	}

	$self = $req_uri = get_permalink();

	$req_uri .= ( strpos( $req_uri, '?' ) ) ? '&' : '?';

	$showbutton = true;
	$backup     = $wp_query;

	// removing groupby, which interferes with display of multi-day events
	
	add_filter( 'posts_where', 'rsvpmaker_calendar_where', 102, 2 );
	add_filter( 'posts_groupby', 'rsvpmaker_calendar_clear' );
	add_filter( 'posts_distinct', 'rsvpmaker_calendar_clear' );

	$paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;

	$querystring = "post_type=rsvpmaker&post_status=publish&posts_per_page=-1&paged=$paged";

	if ( isset( $atts['type'] ) ) {
		$querystring .= '&rsvpmaker-type=' . $atts['type'];
	}

	if ( isset( $atts['add_to_query'] ) ) {
		if ( ! strpos( $atts['add_to_query'], '&' ) ) {
			$atts['add_to_query'] = '&' . $atts['add_to_query'];
		}
		$querystring .= $atts['add_to_query'];
	}

	$wpdb->show_errors();

	$wp_query = new WP_Query( $querystring );

	$testquery = $wp_query;
	// clean up so this doesn't interfere with other operations
	remove_filter( 'posts_where', 'rsvpmaker_calendar_where', 102);

	$eventarray = array();

	if ( have_posts() ) {
		while ( have_posts() ) :
			the_post();

			if(isset($_GET['debug'])) {
				$post->post_content = '';
				$debug .= var_export($post,true)."\n\n";
				$checktime = rsvpmaker_strtotime($post->datetime);
				if($checktime != $post->ts_start)
					$debug .= "MISMATCH TIME $checktime != $post->ts_start \n\n";
				else
					$debug .= "$checktime == $post->ts_start \n\n";

			}

			if ( ! empty( $atts['exclude_type'] ) ) {

				$termscheck = array();

				$terms = get_the_terms( $post->ID, 'rsvpmaker-type' );

				if ( $terms ) {

					foreach ( $terms as $term ) {

						$termscheck[] = $term->slug;

					}
				}

				if ( in_array( $atts['exclude_type'], $termscheck ) ) {

					continue;
				}
			}

			// calendar entry

			if ( empty( $post->post_title ) ) {

				$post->post_title = esc_html__( 'Title left blank', 'rsvpmaker' );
			}

			$keys = array();
			$t = $post->ts_start;
			$event_start_ts = $post->ts_start;
			$event_end_ts = $post->ts_end;
			do {
				$keys[] = rsvpmaker_date( 'Y-m-d', $t );
				$t += DAY_IN_SECONDS;
			} while ($t < $post->ts_end);
			if(1 == sizeof($keys)) {
				$time = ( $post->display_type == 'allday' ) ? '' : '<br />&nbsp;' . rsvpmaker_timestamp_to_time( $event_start_ts, false, $post->timezone );
				if ( ( $post->display_type == 'set' ) && ! empty( $event_end_ts ) ) {
					$time .= '-' . rsvpmaker_timestamp_to_time( $event_end_ts, false, $post->timezone );
				}	
			}
			else 
				$time = '<br>'.rsvpmaker_date($rsvp_options['short_date'],$post->ts_start, $post->timezone) .' - '.rsvpmaker_date($rsvp_options['short_date'],$post->ts_end, $post->timezone);

			if(isset($_GET['debug'])) {
				$debug .= $time."\n\n";
				$time .= $duration_type;
			}

			if ( isset( $_GET['debug'] ) ) {

				$msg = sprintf( '%s %s %s', $post->post_title, $post->datetime, $post->meta_id );

			}

			$itembg_for_post = $default_itembg;
			$event_types = get_the_terms( $post->ID, 'rsvpmaker-type' );
			if ( is_array( $event_types ) ) {
				foreach ( $event_types as $event_type ) {
					if ( ! empty( $event_type->slug ) && ! empty( $type_color_map[ $event_type->slug ] ) ) {
						$itembg_for_post = $type_color_map[ $event_type->slug ];
						break;
					}
				}
			}

			$itemstyle = sprintf( 'color:%s;background-color:%s;font-size:%spx', $default_itemcolor, $itembg_for_post, $atts['itemfontsize'] );
			$item_style_attr = esc_attr( $itemstyle );
			foreach($keys as $key)
				$eventarray[ $key ] = ( isset( $eventarray[ $key ] ) ) ? $eventarray[ $key ] . '<div><a style="'.$item_style_attr.'" class="rsvpmaker-item rsvpmaker-tooltip ' . rsvpmaker_item_class( $post->ID, $post->post_title ) . '" href="' . get_post_permalink( $post->ID ) . '" title="' . esc_attr( $post->post_title ) . '">' .  esc_html( $post->post_title ) . $time . "</a></div>\n" : '<div><a  style="'.$item_style_attr.'" class="rsvpmaker-item rsvpmaker-tooltip ' . rsvpmaker_item_class( $post->ID, $post->post_title ) . '" href="' . get_post_permalink( $post->ID ) . '" title="' . esc_attr( $post->post_title ) . '">' .  esc_html( $post->post_title ) . $time . "</a></div>\n";

	endwhile;

	}

	$wp_query = $backup;

	wp_reset_postdata();

	// calendar display routine

	$nav = isset( $atts['nav'] ) ? $atts['nav'] : 'bottom';

	$months = array( '', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' );

	$cm = ( isset( $_REQUEST['cm'] ) ) ? (int) $_REQUEST['cm'] : (int) rsvpmaker_date( 'm' );
	$cmpad = ($cm < 10) ? '0'.$cm : $cm;

	$cy = ( isset( $_REQUEST['cy'] ) ) ? (int) $_REQUEST['cy'] : (int) rsvpmaker_date( 'Y' );

	$monthname = $months[ $cm ];

	$date = $bom = rsvpmaker_strtotime( 'first day of ' . $monthname . ' ' . $cy );

	$eom = rsvpmaker_strtotime( 'last day of ' . $monthname . ' ' . $cy );

	$nowdate = rsvpmaker_date( 'Y-m-d', $bom );

	$yearmonth = rsvpmaker_date( 'Y-m-', $bom );

	$monthafter = $eom + ( DAY_IN_SECONDS * 32 );

	// Link to previous month (but do not link to too early dates)
	$linktime  = rsvpmaker_strtotime( $cy.'-'.$cmpad.'-01 -1 month' );
	$prev_link = '<a href="' . esc_url( $req_uri . 'cm=' . rsvpmaker_date( 'm', $linktime ) . '&cy=' . rsvpmaker_date( 'Y', $linktime ) ) . '">' . rsvpmaker_date( 'F', $linktime ) . ' ' . rsvpmaker_date( 'Y', $linktime ) . '</a> &lt;';

	// Link to next month (but do not link to too early dates)
	$linktime  = rsvpmaker_strtotime( $cy.'-'.$cmpad.'-01 +1 month' );
	$next_link = '&gt; <a href="' . esc_url( $req_uri . 'cm=' . rsvpmaker_date( 'm', $linktime ) . '&cy=' . rsvpmaker_date( 'Y', $linktime ) ) . '">' . rsvpmaker_date( 'F', $linktime ) . ' ' . rsvpmaker_date( 'Y', $linktime ) . '</a>';

	$linktime     = $bom;
	$page_id      = ( isset( $_GET['page_id'] ) ) ? '<input type="hidden" name="page_id" value="' . (int) $_GET['page_id'] . '" />' : '';

	// $Id: cal.php,v 1.47 2003/12/31 13:04:27 goba Exp $
	// Begin the calendar table

	$content = '<h3 style="text-align: center">' . rsvpmaker_date( '<b>%B %Y</b>', $bom ) . '</h3>';

	if ( ( $nav == 'top' ) || ( $nav == 'both' ) ) { // either it's top or both

		$content .= '<div class="rsvpmaker_nav"><span class="navprev">' . $prev_link . '</span> ' . rsvpmaker_date( 'F', $linktime ) . ' ' . rsvpmaker_date( 'Y', $linktime ) . ' <span class="navnext">' .
		$next_link . '</span></div>';
	}

	$content .= '
<div class="calendarwrapper" style="background-color: #fff; color: #000; margin-bottom: 5px; width: 95%; margin-left: auto; margin-right: auto;" >
<table id="cpcalendar" style="width: 100%" cellspacing="0" cellpadding="3">' . "\n";

	if ( isset( $atts['weekstart'] ) && ( $atts['weekstart'] == 'Monday' ) ) {
		$content .= '<thead>

<tr>

<th>' . esc_html__( 'Monday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Tuesday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Wednesday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Thursday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Friday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Saturday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Sunday', 'rsvpmaker' ) . '</th> 

</tr>

</thead>

';

		$weekstart = 1;

	} else {

		$content .= '<thead>
<tr>

<th>' . esc_html__( 'Sunday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Monday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Tuesday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Wednesday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Thursday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Friday', 'rsvpmaker' ) . '</th> 

<th>' . esc_html__( 'Saturday', 'rsvpmaker' ) . '</th> 

</tr>

</thead>

';

		$weekstart = 0;

	}

	$content .= "\n<tbody><tr id=\"rsvprow1\">\n";

	$rowcount = 1;

	// Generate the requisite number of blank days to get things started

	for ( $days = $i = rsvpmaker_date( 'w', $bom ); $i > $weekstart; $i-- ) {

		$content .= '<td class="notaday">&nbsp;</td>';

	}

	$days = $days - $weekstart;// adjust if first day not sunday

	if ( isset( $_GET['debugpast'] ) ) {

		$todaydate = rsvpmaker_date( 'Y-m-d', rsvpmaker_strtotime( '+2 weeks' ) );

	} else {
		$todaydate = rsvpmaker_date( 'Y-m-d' );
	}

	// Print out all the days in this month

	for ( $i = 1; $i <= rsvpmaker_date( 't', $bom ); $i++ ) {

		// Print out day number and all events for the day

		$thisdate = $yearmonth . sprintf( '%02d', $i );

		$class = ( $thisdate == $todaydate ) ? 'today day' : 'day';

		if ( $thisdate < $todaydate ) {

			$class .= ' past';
		}

		if ( $thisdate > $todaydate ) {

			$class .= ' future';
		}

		$content .= '<td valign="top" class="' . esc_attr( $class ) . '">';

		if ( ! empty( $eventarray[ $thisdate ] ) ) {

			$content .= $i;

			$content .= $eventarray[ $thisdate ];

			$t = rsvpmaker_strtotime( $thisdate );

		} else {
			$content .= '<div class="' . esc_attr( $class ) . '">' . $i . '</div><p>&nbsp;</p>';
		}

		$content .= '</td>';

		// Break HTML table row if at end of week

		if ( ++$days % 7 == 0 ) {

			$content .= "</tr>\n";

			$rowcount++;

			$content .= '<tr id="rsvprow' . esc_attr( $rowcount ) . '">';

		}
	}

	// Generate the requisite number of blank days to wrap things up

	for ( ; $days % 7; $days++ ) {

		$content .= '<td class="notaday">&nbsp;</td>';

	}

	$content .= "\n</tr>";

	$content .= "<tbody>\n";

	// End HTML table of events

	$content .= "\n</table>\n";

	if ( $nav != 'top' ) { // either it's bottom or both

		$content .= '<div class="rsvpmaker_nav"><span class="navprev">' . $prev_link . '</span> ' . rsvpmaker_date( 'F', $linktime ) . ' ' . rsvpmaker_date( 'Y', $linktime ) . ' <span class="navnext">' .

		'' . $next_link . '</span></div>';
	}

	// jump form

	$content .= sprintf( '<form class="rsvpmaker_jumpform" action="%s" method="get"> %s <input type="number" name="cm" value="%s" size="4" class="jumpmonth" />/<input type="number" name="cy" value="%s" size="4" class="jumpyear" /><button>%s</button>%s</form>', esc_url( $self ), esc_html__( 'Month/Year', 'rsvpmaker' ), esc_attr( rsvpmaker_date( 'm', $monthafter ) ), esc_attr( rsvpmaker_date( 'Y', $monthafter ) ), esc_html__( 'Go', 'rsvpmaker' ), $page_id );
	$content .= '<div>';
	$post = $post_backup;

	if(isset($_GET['debug']))
		$content .= "<pre>$debug</pre>";

	return $content;

}











// utility function, template tag

function is_rsvpemail($post_id = 0) {
	global $post;
	if($post_id)
		$post = get_post($post_id);
	if(is_null($post) || empty($post->post_type) )
		return false;
	return $post->post_type == 'rsvpemail';
}

function rsvpmaker_timed( $atts = array(), $content = '' ) {
	if ( ! empty( $atts['start'] ) ) {
		$start = rsvpmaker_strtotime( $atts['start'] );
		$now   = current_time( 'timestamp' );
		if ( $now < $start ) {
			if ( isset( $_GET['debug'] ) ) {
				return sprintf( '<p>start %s / now %s</p>', date( 'r', $start ), date( 'r', $now ) );
			} elseif ( isset( $atts['too_early'] ) ) {
				return '<p>' .  esc_html( $atts['too_early'] ) . '</p>';
			} else {
				return '';
			}
		}
	}

	if ( ! empty( $atts['end'] ) ) {
		$end = rsvpmaker_strtotime( $atts['end'] );
		$now = current_time( 'timestamp' );
		if ( $now > $end ) {
			if ( isset( $_GET['debug'] ) ) {
				return sprintf( '<p>end %s / now %s</p>', date( 'r', $end ), date( 'r', $now ) );
			} elseif ( isset( $atts['too_late'] ) ) {
				return '<p>' .  esc_html( $atts['too_late'] ) . '</p>';
			} else {
				return '';
			}
		}
	}

	if ( ! empty( $atts['post_id'] ) ) {
		$qs = 'posts_per_page=1&p=' . (int) $atts['post_id'];
		if ( $atts['post_type'] ) {
			$qs .= '&post_type=' . $atts['post_type'];
		}
		$cq = new WP_Query( $qs );
		if ( $cq->have_posts() ) :
			$cq->the_post();
			ob_start();
			global $post;
			$post_backup = $post;
			?>

<div id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
<h2 class="entry-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
<div class="entry-content">
			<?php
			the_content();
			?>
</div><!-- .entry-content -->
</div>
			<?php
			$content = ob_get_clean();
			$post    = $post_backup;
	endif;

	}

	// if we clear these two hurdles, return the content
	if ( ! empty( $atts['style'] ) ) {
		$content = '<div style="' . esc_attr( $atts['style'] ) . '">' . $content . '</div>';
	}

	return $content;
}

function rsvpmaker_looking_ahead( $atts ) {

	global $last_time;

	global $events_displayed;

	$listings = '';

	$limit = isset( $atts['limit'] ) ? $atts['limit'] : 10;

	if ( isset( $atts['days'] ) ) {

		$datelimit = $atts['days'] . ' DAY';

	} else {
		$datelimit = '30 DAY';
	}

	if ( ! $last_time ) {

		return 'last time not found';
	}

	$results = rsvpmaker_get_future_events( "meta_value > '" . date( 'Y-m-d', $last_time ) . "' AND meta_value < DATE_ADD('" . date( 'Y-m-d', $last_time ) . "',INTERVAL $datelimit)", $limit, ARRAY_A );

	if ( $results ) {
		foreach ( $results as $row ) {
			if ( in_array( $row['postID'], $events_displayed ) ) {
				continue;
			}

			$t = rsvpmaker_strtotime( $row['datetime'] );
			if ( empty( $dateline[ $row['postID'] ] ) ) {
				$dateline[ $row['postID'] ] = '';
			} else {
				$dateline[ $row['postID'] ] .= ', ';
			}

			$dateline[ $row['postID'] ] .= date( 'M. j', $t );

			$eventlist[ $row['postID'] ] = $row;
		}
	}

	// strpos test used to catch either "headline" or "headlines"

	if ( isset( $eventlist ) && is_array( $eventlist ) ) {
		foreach ( $eventlist as $event ) {
			if ( isset( $atts['permalinkhack'] ) ) {
				$permalink = site_url() . '?p=' . $event['postID'];
			} else {
				$permalink = get_post_permalink( $event['postID'] );
			}
			$listings .= sprintf( '<li><a href="%s">%s</a> %s</li>' . "\n", esc_url_raw( $permalink ),  esc_html( $event['post_title'] ),  esc_html( $dateline[ $event['postID'] ] ) );
		}

		if ( ! empty( $rsvp_options['eventpage'] ) ) {

			$listings .= '<li><a href="' . esc_url( $rsvp_options['eventpage'] ) . '">' . esc_html__( 'Go to Events Page', 'rsvpmaker' ) . '</a></li>';
		}

		if ( isset( $atts['title'] ) ) {
			$listings = '<p><strong>' .  esc_html( $atts['title'] ) . "</strong></p>\n<ul id=\"eventheadlines\">\n$listings</ul>\n";
		} else {
			$listings = "<ul id=\"eventheadlines\">\n$listings</ul>\n";
		}
	}//end if $eventlist
	return $listings;
}

function get_adjacent_rsvp_join( $join ) {
	global $post;
	$event_table = get_rsvpmaker_event_table();
	if ( $post->post_type != 'rsvpmaker' ) {
		return $join;
	}
	global $wpdb;
	return $join . ' JOIN ' . $event_table . ' ON p.ID=' . $event_table . ".event ";
}

add_filter( 'get_previous_post_join', 'get_adjacent_rsvp_join' );
add_filter( 'get_next_post_join', 'get_adjacent_rsvp_join' );

function get_adjacent_rsvp_sort( $sort ) {
	global $post;
	if ( $post->post_type != 'rsvpmaker' ) {
		return $sort;
	}
	global $wpdb;
	$sort = str_replace( 'p.post_date', 'date', $sort );
	return $sort;
}

add_filter( 'get_previous_post_sort', 'get_adjacent_rsvp_sort' );
add_filter( 'get_next_post_sort', 'get_adjacent_rsvp_sort' );

function get_adjacent_rsvp_where( $where ) {
	global $post;
	if ( $post->post_type != 'rsvpmaker' ) {
		return $where;
	}
	if ( ! get_rsvp_date( $post->ID ) ) { // if not an event, we don't want to display adjacent post links
		return 'WHERE false';
	}
	global $wpdb;

	$op = strpos( $where, '>' ) ? '>' : '<';

	$event = get_rsvpmaker_event($post->ID);
	$current_event_date = (isset($event->date)) ? "'".$event->date."'" : ' CURDATE() ';

	$where  = " WHERE date $op $current_event_date AND p.ID != $post->ID AND p.post_type='rsvpmaker' ";

	return $where;
}

add_filter( 'get_previous_post_where', 'get_adjacent_rsvp_where' );

add_filter( 'get_next_post_where', 'get_adjacent_rsvp_where' );

// based on https://gist.github.com/hugowetterberg/81747


function rsvpmaker_to_ical() {
	global $post;
	global $rsvp_options;
	global $wpdb;

	if ( ! isset( $post->post_type ) || ( $post->post_type != 'rsvpmaker' ) ) {
		return;
	}
	header( 'Content-type: text/calendar; charset=utf-8' );

	header( 'Content-Disposition: attachment; filename=' . $post->post_name . '.ics' );
	$ical_data = rsvpmaker_to_ical_email($post->ID);//call without email parameters to get core content
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar format requires raw output without escaping
	echo $ical_data;
	exit;
}

function rsvpmaker_to_gcal( $post, $datetime, $duration ) {
	$venue_meta = get_post_meta( $post->ID, 'venue', true );
	$venue = ( empty( $venue_meta ) ) ? 'See: ' . get_permalink( $post->ID ) : $venue_meta;
	return sprintf( 'http://www.google.com/calendar/event?action=TEMPLATE&amp;text=%s&amp;dates=%s/%s&amp;details=%s&amp;location=%s&amp;trp=false&amp;sprop=%s&amp;sprop=name:%s', urlencode( $post->post_title ), rsvpmaker_get_utc_ical( $datetime ), rsvpmaker_get_utc_ical( $duration ), urlencode( get_bloginfo( 'name' ) . ' ' . get_permalink( $post->ID ) ), urlencode($venue), get_permalink( $post->ID ), urlencode( get_bloginfo( 'name' ) ) );
}

function rsvpmaker_get_utc_ical( $timestamp ) {

	return gmdate( 'Ymd\THis\Z', rsvpmaker_strtotime( $timestamp ) );

}
function rsvp_row_to_profile( $row ) {
	if ( empty( $row['details'] ) ) {
		$profile = array();

	} else {
		$profile = unserialize( $row['details'] );
	}

	if ( is_array( $row ) ) {
		foreach ( $row as $field => $value ) {
			if('details' != $field)
				$profile[ $field ] = $value;
		}
	}
	return $profile;
}

function rsvpmaker_allowed_profile_fields_for_event( $event_id ) {
	global $rsvp_options;

	$allowed = array(
		'first' => true,
		'last'  => true,
		'email' => true,
		'phone' => true,
		'note'  => true,
	);

	$event_id = (int) $event_id;
	if ( empty( $event_id ) ) {
		return $allowed;
	}

	$form_id = (int) get_post_meta( $event_id, '_rsvp_form', true );
	if ( empty( $form_id ) && ! empty( $rsvp_options['rsvp_form'] ) ) {
		$form_id = (int) $rsvp_options['rsvp_form'];
	}

	if ( empty( $form_id ) ) {
		return $allowed;
	}

	$form_post = get_post( $form_id );
	if ( empty( $form_post ) || empty( $form_post->post_content ) ) {
		return $allowed;
	}

	$form_source = (string) $form_post->post_content;

	$patterns = array(
		'/"slug"\s*:\s*"([A-Za-z0-9_]+)"/',
		'/name="profile\[([A-Za-z0-9_]+)\]"/',
		'/\bslug\s*=\s*"([A-Za-z0-9_]+)"/',
		'/\bslug\s*=\s*([A-Za-z0-9_]+)/',
	);

	foreach ( $patterns as $pattern ) {
		if ( preg_match_all( $pattern, $form_source, $matches ) && ! empty( $matches[1] ) ) {
			foreach ( $matches[1] as $name ) {
				$key = sanitize_key( $name );
				if ( ! empty( $key ) ) {
					$allowed[ $key ] = true;
				}
			}
		}
	}

	return $allowed;
}





function rsvpmaker_examine_query( $request ) {

	$log = var_export( $request, true );

	return $request;

}
function rsvpmaker_facebook_meta() {

	global $post;

	global $rsvp_options;

	if ( ! isset( $post->post_type ) || ( $post->post_type != 'rsvpmaker' ) ) {

		return; // don't mess with other post types
	}

	$date = rsvpmaker_short_date( $post->ID, true );

	$title = get_the_title( $post->ID );

	$titlestr = $title . ' - ' . $date . ' - ' . get_bloginfo( 'name' );

	printf( '<meta property="og:title" content="%s" /><meta property="twitter:title" content="%s" />', esc_attr( $titlestr ), esc_attr( $titlestr ) );
}

function rsvpmaker_ylchat( $atts ) {

	global $post;

	preg_match( '/(https:\/\/www.youtube.com\/watch\?v=|https:\/\/youtu.be\/)([^\s]+)/', $post->post_content, $matches );

	if ( ! isset( $matches[2] ) ) {
		return;
	}

	$url = sprintf( 'https://www.youtube.com/live_chat?v=%s&amp;embed_domain=%s', esc_attr( $matches[2] ), esc_attr( sanitize_text_field($_SERVER['SERVER_NAME']) ) );

	$login_url = 'https://accounts.google.com/ServiceLogin?uilel=3&service=youtube&hl=en&continue=https%3A%2F%2Fwww.youtube.com%2Fsignin%3Ffeature%3Dcomments%26next%3D%252Flive_chat%253Fis_popout%253D1%2526v%253D' . esc_attr( $matches[2] ) . '%26hl%3Den%26action_handle_signin%3Dtrue%26app%3Ddesktop&passive=true';

	$test = file_get_contents( $url );

	if ( strpos( $test, 'live-chat-unavailable' ) ) {
		return;
	}

	$note = ( isset( $atts['note'] ) ) ? '<p>' .  esc_html( $atts['note'] ) . '</p>' : '';

	$width = ( isset( $atts['width'] ) ) ? esc_attr( $atts['width'] ) : '100%';

	$height = ( isset( $atts['height'] ) ) ? esc_attr( $atts['height'] ) : '200';

	if ( isset( $_GET['height'] ) ) {

		$height = (int) $_GET['height'];
	}

	return $note . sprintf( '<iframe src="%s" width="%s" height="%s"></iframe>', esc_url_raw( $url ), esc_attr( $width ), esc_attr( $height ) ) . sprintf( '<p>%s <a href="%s" target="_blank">%s</a>. %s</p>', esc_html__( 'If the chat prompt does not appear below,', 'rsvpmaker' ), $login_url, esc_html__( 'please login to your YouTube/Google account', 'rsvpmaker' ), esc_html__( 'Then refresh this window.', 'rsvpmaker' ) );

}
function rsvpmaker_next( $atts = array( 'post_id' => 'next' ) ) {
	if ( ! empty( $atts['rsvp_on'] ) ) {

		$atts['post_id'] = 'nextrsvp';
	}

	return rsvpmaker_one( $atts );
}
function rsvpmaker_one( $atts = array() ) {
	rsvpmaker_email_content_minfilters();

	if ( isset( $atts['one_format'] ) ) {

		$atts['format'] = $atts['one_format'];
	}

	if ( empty( $atts['format'] ) ) {
		$atts['format'] = rsvpmaker_is_email_context() ? 'button' : 'with_form';
	}

	$atts['limit'] = 1;

	$atts['hideauthor'] = 1;

	if ( empty( $atts['post_id'] ) || ( $atts['post_id'] == 'next' ) ) {

		$atts['post_id'] = '';

	} elseif ( $atts['post_id'] == 'nextrsvp' ) {

		$event = get_next_rsvp_on();

		if ( $event ) {

			$atts['post_id'] = $event->ID;

		} else {
			return;
		}
	}

	return rsvpmaker_upcoming( $atts );

}
function rsvpmaker_compact_format( $post, $atts = array() ) {
	global $rsvp_options;

	$post_id = $post->ID;

	global $events_displayed;

	ob_start();

	echo '<div class="rsvpmaker_compact">';

	$dateblock = ', ' . rsvpmaker_short_date( $post->ID, true );

	$dateblock = str_replace( ':00', '', $dateblock );

	?>

<div id="rsvpmaker-<?php echo esc_attr( $post_id ); ?>" itemscope itemtype="http://schema.org/Event" >  

<p class="rsvpmaker-compact-title" itemprop="url"><span itemprop="name">
	<?php
	echo  esc_html( get_the_title( $post ) );
	echo wp_kses_post($dateblock);
	?>
</span></p>

	<?php

	if ( isset( $atts['show_form'] ) ) {

		echo wp_kses( rsvpmaker_form( $atts ), dcarr_kses_form() );

	} else {

		echo wp_kses( get_rsvp_link( $post_id ), dcarr_kses_form() );

	}

	echo '</div></div><!-- end rsvpmaker_compact -->';

	return ob_get_clean();

}
function rsvpmaker_next_rsvps( $atts = array() ) {
	if ( is_admin() ) {
		return;
	}

	global $wp_query, $post, $dataloop, $rsvp_options;

	$dataloop = true;

	$atts['posts_per_page'] = ( empty( $atts['number_of_posts'] ) ) ? 5 : $atts['number_of_posts'];

	$rsvp_only = ! isset( $atts['rsvp_only'] ) || (!empty( $atts['rsvp_only'] ) && 'false' !== $atts['rsvp_only'] && '0' !== $atts['rsvp_only']);

	if ( $rsvp_only ) {
		$atts['meta_key'] = '_rsvp_on';
		$atts['meta_value'] = '1';
	}

	$backup_query = $wp_query;

	$backup_post = $post;

	$wp_query = rsvpmaker_upcoming_query( $atts );

	$output = $list = '';

	$count = 0;

	if ( have_posts() ) {

		$output .= '<div class="rsvpmaker_next_events">';

		while ( have_posts() ) :
			the_post();

			$count++;

			if ( $count == 1 ) {

				$output .= '<div class="rsvpmaker_next_events_featured">';

				$url = get_permalink( $post->ID );

				$output .= '<h2 class="rsvpmaker-compact-title" itemprop="url"><span itemprop="name"><a href="' . esc_url( $url ) . '">' .  esc_html( get_the_title( $post ) ) . '</a></span></h2>';

				$d = rsvp_date_block( $post->ID );
				$output .= $d['dateblock'];

				$output .= get_rsvp_link( $post->ID );

				$output .= '</div><!-- end next featured -->';

			} else {

				if ( empty( $list ) ) {

					$list = '<ul>';
				}

				$url = get_permalink( $post->ID ) . '#rsvpnow';
				if(empty($post->ts_start)) {
					$event = get_rsvpmaker_event($post->ID);
					$post->ts_start = $event->ts_start;
				}
				$datetime = rsvpmaker_date( '', $post->ts_start );

				$list .= sprintf( '<li><a href="%s">%s</a></li>', esc_url_raw( $url ),  esc_html( $post->post_title . '&#8212;' . $datetime ) );

			}

		endwhile;

		if ( ! empty( $list ) ) {

			$list .= '</ul>';

			$output .= $list;

		}

		$output .= '</div><!-- end rsvpmaker_next_events -->';

	}

	$wp_query = $backup_query;

	$post = $backup_post;

	wp_reset_postdata();

	return $output;

}

function rsvpmaker_replay_form( $event_id ) {

	if ( is_rsvpmaker_future( $event_id, 1 ) ) {
		$permalink = get_permalink( $event_id );
		return sprintf( '<a href="%s">%s</a>', $permalink, esc_html__( 'Please register' ) );
	}

	// if start time in the future (or within one hour)

	global $post;

	$permalink         = get_permalink( $post->ID );
	$form              = get_post_meta( $event_id, '_rsvp_form', true );
	$rsvp_instructions = get_post_meta( $event_id, '_rsvp_instructions', true );
	ob_start();
	if ( isset( $_GET['err'] ) ) {
		echo '<div style="padding: 10px; margin: 10px; width: 100%; border: medium solid red;">' .  esc_html( sanitize_text_field($_GET['err']) ) . '</div>';
	}
	?>

<form id="rsvpform" action="<?php echo esc_attr($permalink); ?>" method="post">
<?php if ( defined( 'RSVPMAKER_NONCE_ACTION' ) && defined( 'RSVPMAKER_NONCE_FIELD' ) ) { wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); } ?>
<input type="hidden" name="replay_rsvp" value="<?php echo esc_attr($permalink); ?>" />

<h3 id="rsvpnow"><?php  esc_html_e( 'Please Register', 'rsvpmaker' ); ?></h3> 

	<?php
	if ( $rsvp_instructions ) {
		echo '<p>' . wp_kses_post( nl2br( $rsvp_instructions ) ) . '</p>';
	}
	?>
	<?php
	rsvpmaker_basic_form( $form );

	global $rsvp_required_field;
	$rsvp_required_field['email'] = 'email';// at a minimum

	if ( function_exists( 'rsvpmaker_recaptcha_output' ) ) {
		rsvpmaker_recaptcha_output();
	}

	echo '<div id="jqerror"></div><input type="hidden" name="required" id="required" value="' . esc_attr( implode( ',', $rsvp_required_field ) ) . '" />';
	?>
		<p>
		  <input type="submit" id="rsvpsubmit" style="<?php echo esc_attr(get_rsvp_submit_button_css()); ?>" name="Submit" value="<?php  esc_html_e( 'Submit', 'rsvpmaker' ); ?>" /> 
		</p> 
<input type="hidden" name="rsvp_id" id="rsvp_id" value="" /><input type="hidden" id="event" name="event" value="<?php echo esc_attr( $event_id ); ?>" /><input type="hidden" name="landing_id" value="<?php echo esc_attr( $post->ID ); ?>" /><?php if ( defined( 'RSVPMAKER_NONCE_ACTION' ) && defined( 'RSVPMAKER_NONCE_FIELD' ) ) { wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); } ?>

</form>	

	<?php
	return ob_get_clean();
}

// keep jetpack from messing up

function rsvpmaker_no_related_posts( $options ) {
	global $post;
	if ( ( $post->post_type == 'rsvpmaker' ) || ( $post->post_type == 'rsvpemail' ) ) {
		$options['enabled'] = $options['headline'] = false;
	}
	return $options;
}

add_filter( 'jetpack_relatedposts_filter_options', 'rsvpmaker_no_related_posts' );



function clear_rsvp_cookies() {
	if ( isset( $_GET['clear'] ) ) {
		if ( isset( $_COOKIE ) ) {
			foreach ( $_COOKIE as $name => $value ) {
				if ( strpos( $name, 'svp_for' ) ) {
					setcookie( $name, 0 );// set to no value
					echo ' clear ' .  esc_html( $name );
				}
			}
		}
	}

}

function rsvpmaker_sked_to_text( $sked ) {

	global $rsvp_options;

	$s = '';

		$weeks = ( empty( $sked['week'] ) ) ? array( 0 ) : $sked['week'];

		$dows = ( empty( $sked['dayofweek'] ) ) ? array() : $sked['dayofweek'];

		$dayarray = array( esc_html__( 'Sunday', 'rsvpmaker' ), esc_html__( 'Monday', 'rsvpmaker' ), esc_html__( 'Tuesday', 'rsvpmaker' ), esc_html__( 'Wednesday', 'rsvpmaker' ), esc_html__( 'Thursday', 'rsvpmaker' ), esc_html__( 'Friday', 'rsvpmaker' ), esc_html__( 'Saturday', 'rsvpmaker' ) );

		$weekarray = array( esc_html__( 'Varies', 'rsvpmaker' ), esc_html__( 'First', 'rsvpmaker' ), esc_html__( 'Second', 'rsvpmaker' ), esc_html__( 'Third', 'rsvpmaker' ), esc_html__( 'Fourth', 'rsvpmaker' ), esc_html__( 'Last', 'rsvpmaker' ), esc_html__( 'Every', 'rsvpmaker' ), esc_html__( 'Fifth', 'rsvpmaker' ) );

	if ( (int) $weeks[0] == 0 ) {

		$s = esc_html__( 'Schedule Varies', 'rsvpmaker' );

	} else {

		foreach ( $weeks as $week ) {

			if ( empty( $s ) ) {

				$s = '';

			} else {
				$s .= '/ ';
			}

			$s .= (empty($weekarray[ (int) $week ])) ? '' : $weekarray[ (int) $week ] . ' ';

		}

		if ( $dows && is_array( $dows ) ) {

			foreach ( $dows as $dow ) {

				$s .= empty($dayarray[ (int) $dow ]) ? '' : $dayarray[ (int) $dow ] . ' ';
			}
		}
	}

		$t = rsvpmaker_mktime( $sked['hour'], $sked['minutes'], 0, date( 'n' ), date( 'j' ), date( 'Y' ), $sked['timezone'] );

		$dateblock = $s . ' ' . rsvpmaker_timestamp_to_time( $t, true, $sked['timezone'] );

	return $dateblock;

}

function rsvpmaker_signed_up_ajax( $post_id ) {

	global $wpdb, $rsvp_options;

	$sql = $wpdb->prepare("SELECT count(*) FROM %i WHERE event=%d AND yesno=1 ORDER BY id DESC",$wpdb->prefix . "rsvpmaker",$post_id);

	$total = (int) $wpdb->get_var( $sql );

	$rsvp_max = get_post_meta( $post_id, '_rsvp_max', true );

	if ( $total ) {

		$output = $total . ' ' . esc_html__( 'signed up so far.', 'rsvpmaker' );

		if ( $rsvp_max ) {

			$output .= ' ' . esc_html__( 'Limit', 'rsvpmaker' ) . ': ' . $rsvp_max;
		}

		return $output;

	}

}
function rsvpmaker_exclude_templates_special( $query ) {
	if ( is_admin() || ! $query->is_search() ) {

		return;
	}

	$query->set(
		'meta_query',
		array(

			array(

				'key'     => '_rsvpmaker_special',

				'compare' => 'NOT EXISTS',

			),

			array(

				'key'     => '_sked_template',

				'compare' => 'NOT EXISTS',

			),

			array(

				'key'     => '_sked',

				'compare' => 'NOT EXISTS',

			),
		)
	);
}

add_action( 'pre_get_posts', 'rsvpmaker_exclude_templates_special' );

function rsvpmaker_author_page( $query ) {

	if ( ! is_admin() && ! empty( $query->is_author ) && empty( $query->query_vars['suppress_filters'] ) ) {

		$query->set( 'post_type', array( 'post', 'rsvpmaker' ) );

		$query->set( 'post_parent', 0 );

	}

	return $query;

}

add_filter( 'pre_get_posts', 'rsvpmaker_author_page' );

//works with rsvpmaker/button block
function get_rsvp_link_custom( $post_id = 0, $rsvp_link_template ='' ) {
	global $rsvp_options, $wpdb;
	if(strpos($rsvp_link_template,'://'))
		return $rsvp_link_template;

	$login_required = get_post_meta($post_id,'_rsvp_login_required',true);
	$rsvp_max = get_post_meta($post_id,'_rsvp_max',true);
	$rsvp_start = (int) get_post_meta($post_id,'_rsvp_start',true);
	if ( !is_rsvpmaker_deadline_future( $post_id) ) {
		return '<p class="rsvp_status">' . esc_html__( 'RSVP deadline is past', 'rsvpmaker' ) . '</p>';
	} 	
	if($rsvp_max) {
		$sql = $wpdb->prepare("SELECT count(*) FROM %i WHERE event=%d AND yesno=1",$wpdb->prefix . "rsvpmaker",$post_id);
		$total = $wpdb->get_var( $sql );
		if( $total >= $rsvp_max )
			return '<p class="rsvp_status">' .  esc_html__( 'RSVPs are closed', 'rsvpmaker' ) . '</p>';	
	}
	$now = time();
	if($rsvp_start && ($now < $rsvp_start))
		return '<p class="rsvp_status">' .  esc_html(__( 'RSVPs accepted starting: ', 'rsvpmaker' ) . mb_convert_encoding( rsvpmaker_date( $rsvp_options['long_date'], $rsvp_start  ), 'UTF-8' ) ) . '</p>';

	$rsvp_link_template = preg_replace('/href="[^"]+"/','href="%s#rsvpnow"', $rsvp_link_template);
	$rsvplink = get_permalink( $post_id );
	if($login_required && !is_user_logged_in())
		$rsvplink = wp_login_url($rsvplink);

	if(isset($_GET['rsvp']))
		$rsvp_id = intval($_GET['rsvp']);
	elseif(isset($_GET['update']))
		$rsvp_id = intval($_GET['update']);
	elseif(isset($_COOKIE[ 'rsvp_for_' . $post_id ]))
		$rsvp_id = intval($_COOKIE[ 'rsvp_for_' . $post_id ]);
	else
		$rsvp_id = 0;

	if($rsvp_id) 
	{
		if($wpdb->get_var($wpdb->prepare("SELECT id from %i where id=%d",$wpdb->prefix."rsvpmaker",$rsvp_id))) {
			$update_args = array('update'=>$rsvp_id,'t'=>time());
			// $rsvp_id comes from the request/cookie here: only pass a key along if the requester already holds authority.
			if(rsvpmaker_can_modify_rsvp($rsvp_id,$post_id))
				$update_args['k'] = rsvpmaker_update_key($rsvp_id,$post_id);
			$rsvplink = add_query_arg($update_args,$rsvplink);
			$rsvp_link_template = preg_replace('/>[^<]+<\/a>/','>'.$rsvp_options['update_rsvp'].'</a>',$rsvp_link_template);
		}
	}
	if ( ! is_user_logged_in() && get_post_meta( $post_id, '_rsvp_login_required', true ) ) {
		$rsvplink = wp_login_url( $rsvplink );
	}
	return sprintf( $rsvp_link_template, $rsvplink );
}

function get_rsvp_link( $post_id = 0, $justlink = false, $email = '', $rsvp_id = 0 ) {

	global $rsvp_options, $rsvp_link_template;
	$link_template_post = get_option('rsvpmaker_link_template_post');

	if(empty($rsvp_link_template)) {
		if($link_template_post) {
			$tpost = get_post($link_template_post);
			$rsvp_link_template = (empty($tpost->post_content)) ? '' :  $tpost->post_content; 
		}
	}
	if(empty($rsvp_link_template)) {
		$rsvp_link_template = '<!-- wp:buttons -->
		<div class="wp-block-buttons"><!-- wp:button {"style":{"color":{"background":"#f71b1b","text":"#ffffff"}},"className":"rsvplink"} -->
		<div class="wp-block-button rsvplink"><a class="wp-block-button__link has-text-color has-background wp-element-button" style="color:#ffffff;background-color:#f71b1b" href="%s">RSVP Now!</a></div>
		<!-- /wp:button --></div>
		<!-- /wp:buttons -->';
		$newpost['post_title'] = 'RSVP Now! button template';	
		$newpost['post_type'] = 'rsvpmaker_form';
		$newpost['post_status'] = 'publish';
		$newpost['post_content'] = $rsvp_link_template;
		$link_template_post = wp_insert_post($newpost);
		update_option('rsvpmaker_link_template_post',$link_template_post);		
	}
	if(empty($rsvp_options['rsvp_button']) || $rsvp_options['rsvp_button'] != $link_template_post) {
		$rsvp_options['rsvp_button'] = $link_template_post;
		update_option('RSVPMAKER_Options',$rsvp_options);
	}
	if(empty($post_id))
		return $rsvp_link_template;

	$rsvplink = ($post_id) ? get_permalink( $post_id ) : '%s';

	if(empty($email))
		$rsvplink = add_query_arg( 'e', '*|EMAIL|*', $rsvplink );
	else
		$rsvplink = add_query_arg( 'e', $email, $rsvplink );

	if($rsvp_id) {
		// $rsvp_id is passed by trusted server code (confirmations, reminders), so a signed key is included.
		$rsvplink = add_query_arg(array('update'=>$rsvp_id,'t'=>time(),'k'=>rsvpmaker_update_key($rsvp_id,$post_id)),$rsvplink);
		$rsvp_link_template = preg_replace('/>[^<]+<\/a>/','>'.$rsvp_options['update_rsvp'].'</a>',$rsvp_link_template);
	}
	$rsvplink .= '#rsvpnow';

	if ( ! is_user_logged_in() && get_post_meta( $post_id, '_rsvp_login_required', true ) ) {

		$rsvplink = wp_login_url( $rsvplink );
	}

	if ( $justlink ) {

		return $rsvplink; // just the link, otherwise return button
	}
	return sprintf( $rsvp_link_template, $rsvplink );
}

function get_rsvp_submit_button_css() {
	$css = get_option('rsvpmaker_submit_button_css');
	if(!$css) 
		$css = 'box-shadow: rgb(230, 122, 115) 0px 39px 0px -24px inset; background-color: rgb(228, 104, 93); border-radius: 4px; border: 1px solid rgb(255, 255, 255); display: inline-block; cursor: pointer; color: rgb(255, 255, 255); font-size: 20px; padding: 6px 15px; text-decoration: none; text-shadow: rgb(178, 62, 53) 0px 1px 0px;';
	return $css;
}

function rsvpdateblock( $atts = array() ) {
	global $post;
	if(isset($atts['post_id']))
		$post = get_post(intval($atts['post_id']));
	$dateblock = rsvpmaker_format_event_dates( $post->ID, rsvpmaker_is_template($post->ID), $atts );
	$alignclass = (empty($atts['alignment'])) ? '' : 'has-text-align-'.$atts['alignment'];
	return '<div class="dateblock '.$alignclass.'">' . $dateblock. "\n</div>\n";
}

function rsvptitledate($atts) {
	global $post, $rsvp_options;
	$separator = (empty($atts['separator'])) ? ' - ' : $atts['separator'];
	$event = get_rsvpmaker_event($post->ID);
	$date = rsvpmaker_date($rsvp_options['long_date'],$event->ts_start,$event->timezone);
	$time = rsvpmaker_date($rsvp_options['time_format'],$event->ts_start,$event->timezone);
	$permalink = get_permalink($post->ID);
	$title =  esc_html($post->post_title).$separator.$date;
	$style = 'display:block;';
	if(!empty($atts['bold']))
		$style .= 'font-weight: bold;';
	if(!empty($atts['italic']))
		$style .= 'font-style: italic;';
	$alignclass = (empty($atts['align'])) ? '' : 'class="has-text-align-'.esc_attr($atts['align']).'"';

	if($style)
		$style = ' style="'.$style.'" ';
	if(!empty($atts['show_time']))
		$title .= ' '.$time;
	printf( '<a href="%s" %s %s>%s</a>', esc_url( $permalink ), esc_attr( trim( $style ) ), esc_attr( $alignclass ),  esc_html( $title ) );
}

function rsvpmaker_format_event_dates( $post_id, $template = false, $atts = array() ) {

	global $post, $rsvp_options;

	if ( is_admin() ) {
		return;
	}

	if ( empty( $post_id ) ) {

		$post_id = $post->ID;
	}
	$permalink = get_permalink( $post_id );
	$custom_fields = get_post_custom( $post_id );
	$time_format = $rsvp_options['time_format'];

	$dur = $tzbutton = '';
	if ( ! strpos( $time_format, 'T' ) && isset( $custom_fields['_add_timezone'][0] ) && $custom_fields['_add_timezone'][0] ) {
		$time_format .= ' T';
	}
	$dateblock = '<div class="dateblock">';

	if($template) {
		$sked = rsvpmaker_get_template_sked( $post->ID );
		$occur = array('Varies','First','Second','Third','Fourth','Last','Every');
		$schedule = '';
		$day = 'tomorrow';
		if(is_array($sked))
		foreach($sked as $index => $value) {
			if(in_array($index,$occur) && $value)
				$schedule .= ' '.$index;
			if(strpos($index,'day') && $value) {
				if($day == 'tomorrow')
					$day = $index;
				$schedule .= ' '.$index;
			}
		}
		$dateblock .= '<p><em>Template '.$schedule.' displayed using '.$day."'s date</em> <br />" . sprintf( '<a href="%s">%s</a></p>', admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t=' . $post_id ), esc_html__( 'Create/update events from template', 'rsvpmaker' ) );
		$t = rsvpmaker_strtotime( $day.' ' . $sked['hour'] . ':' . $sked['minutes'] );
		if(!empty($sked['end']))
			$endt = rsvpmaker_strtotime( $day.' ' . $sked['end'] );
		else
			$endt = $t + HOUR_IN_SECONDS;
		$eventrow = (object) array('date' => rsvpmaker_date('Y-m-d H:i:s',$t),'enddate' => rsvpmaker_date('Y-m-d H:i:s',$endt));
	}
	else {
		$eventrow = get_rsvpmaker_event( $post_id );
		if(empty($eventrow)){
			return;// don't do for non dated events
		}
		$t = (int) $eventrow->ts_start;			
		$endt = (isset($eventrow->ts_end)) ? (int) $eventrow->ts_end : 0;
	}

		$dateblock .= '<div id="startdate' . esc_attr( $post_id ) . '" itemprop="startDate" datetime="' . date( 'c', $t ) . '">';
		$startdate = rsvpmaker_date( $rsvp_options['long_date'], $t );
		$dateblock .= mb_convert_encoding( $startdate, 'UTF-8' );

		$dur = (isset($eventrow->display_type)) ? $eventrow->display_type : '';

		if ( $dur == 'set' && $endt ) {
			$enddate = rsvpmaker_date( $rsvp_options['long_date'], $endt );
			if($startdate == $enddate) {
				$dateblock .= '<span class="time"> ' . rsvpmaker_timestamp_to_time( $t );
				$dateblock .= ' <span class="end_time"> ' . esc_html__( 'to', 'rsvpmaker' ) . ' ' . rsvpmaker_timestamp_to_time( $endt ) . '</span>';	
				$dateblock .= '</span>';	
			}
			else {
				$dateblock .= '<span class="time"> ' . rsvpmaker_timestamp_to_time( $t ) . '</span>';
				$dateblock .= ' <span class="end_time"> <br />' . esc_html__( 'to', 'rsvpmaker' ) . ' ' . mb_convert_encoding( $enddate, 'UTF-8' ) . ' ' . rsvpmaker_timestamp_to_time( $endt ) . '</span>';	
			}
		} 
		elseif ( ( $dur != 'allday' ) ) {
			$dateblock .= '<span class="time"> ' . rsvpmaker_timestamp_to_time( $t ) . '</span>';
		}

		$dateblock .= '</div>';// end startdate div

		if ( isset( $custom_fields['_convert_timezone'][0] ) && $custom_fields['_convert_timezone'][0] ) {
			if ( rsvpmaker_is_email_context() ) {
				$tz_url = esc_url_raw( add_query_arg( 'tz', $post_id, get_permalink( $post_id ) ));
				$tzbutton = sprintf( ' | <a href="%s">%s</a>', $tz_url, esc_html__( 'Show in My Time Zone', 'rsvpmaker' ) );

			} else {

				$atts['time'] = $eventrow->date;

				if ( ! empty( $eventrow->display_type ) ) {

					$atts['end'] = $eventrow->enddate;
				}

				$atts['abbrev'] = rsvpmaker_date('T',$t);

				$tzbutton = rsvpmaker_timezone_converter( $atts );

			}

			$dateblock .= '<div><span id="timezone_converted' . esc_attr( $post_id ) . '"></span><span id="extra_timezone_converted' . esc_attr( $post_id ) . '"></span></div>';

		}

		if ( ( ( ! empty( $rsvp_options['calendar_icons'] ) && ! isset( $custom_fields['_calendar_icons'][0] ) ) || ! empty( $custom_fields['_calendar_icons'][0] ) ) ) {

			$j = ( strpos( $permalink, '?' ) ) ? '&' : '?';

			if ( rsvpmaker_is_email_context() ) {

				$dateblock .= sprintf( '<div class="rsvpcalendar_buttons"> <a href="%s" target="_blank">Google Calendar</a> | <a href="%s">Outlook/iCal</a> %s</div>', esc_url( rsvpmaker_to_gcal( $post, $eventrow->date, $eventrow->enddate ) ), esc_url( $permalink . $j . 'ical=1' ), $tzbutton );

			} else {
				$dateblock .= sprintf( '<div class="rsvpcalendar_buttons"><a href="%s" target="_blank" title="%s"><img src="%s" border="0" width="25" height="25" /></a>&nbsp;<a href="%s" title="%s"><img src="%s"  border="0" width="28" height="25" /></a> %s</div>', esc_url( rsvpmaker_to_gcal( $post, $eventrow->date, $eventrow->enddate ) ), esc_attr( esc_html__( 'Add to Google Calendar', 'rsvpmaker' ) ), esc_url( plugins_url( 'rsvpmaker/button_gc.gif' ) ), esc_url( $permalink . $j . 'ical=1' ), esc_attr( esc_html__( 'Add to Outlook/iCal', 'rsvpmaker' ) ), esc_url( plugins_url( 'rsvpmaker/button_ical.gif' ) ), $tzbutton );
			}
		} elseif ( ! empty( $custom_fields['_convert_timezone'][0] ) ) { // convert button without calendar icons

			$dateblock .= '<div class="rsvpcalendar_buttons">' . $tzbutton . '</div>';
		}

		if(!empty($_GET['qr']) || !empty($atts['qr']))
			$dateblock .= rsvpmaker_qr([]);

		$dateblock .= '</div>';// end of dateblock div

	return $dateblock;// .'<span class="format_function">test<span></div>';

}

function rsvpmaker_date_element( $atts = array() ) {
	global $post, $rsvp_options;
	if(empty($atts['show']))
		return;
	if(empty($post->ts_start)) {
		$event = get_rsvpmaker_event($post->ID);
		$post->ts_start = $event->ts_start;
		$post->ts_end = $event->ts_end;
		$post->timezone = $event->timezone;
		$post->date = $event->date;
		$post->enddate = $event->enddate;
	}
	$style = (isset($atts['align'])) ? 'style="text-align: '.$atts['align'].'" ' : '';
	if(('start' == $atts['show']) || ('end' == $atts['show']) || ('start_and_end' == $atts['show']) ) {
		$start_format = (empty($atts['start_format'])) ? $rsvp_options['long_date'].' '.$rsvp_options['time_format'] : $atts['start_format'];
		$end_format = (empty($atts['end_format'])) ? $rsvp_options['time_format'] : $atts['end_format'];
		$post_id = $post->ID;
		$separator = (isset($atts['separator'])) ? $atts['separator'] : ' - ';
		$permalink = get_permalink( $post_id );
		$custom_fields = get_post_custom( $post_id );
		$time_format = $rsvp_options['time_format'];	
		$timezone = (isset($atts['timezone'])) ?  (!empty($atts['timezone']) && $atts['timezone'] != 'false') : isset($custom_fields['_add_timezone'][0]);
		$output = '';
		if('start_and_end' == $atts['show'])
			$output = rsvpmaker_date($start_format,$post->ts_start,$post->timezone).$separator.rsvpmaker_date($end_format,$post->ts_end,$post->timezone);
		elseif('start' == $atts['show'])
			$output = rsvpmaker_date($start_format,$post->ts_start,$post->timezone);
		elseif('end' == $atts['show'])
			$output = rsvpmaker_date($end_format,$post->ts_end,$post->timezone);
		if($timezone)
			$output .= rsvpmaker_date(' T',$post->ts_end);
		return '<div '.$style.'>'.$output.'</div>';
	}
	elseif('icons' == $atts['show']) {
		$output = '';
		$j = ( strpos( $permalink, '?' ) ) ? '&' : '?';

		if ( rsvpmaker_is_email_context() ) {
			$output = sprintf( '<div '.$style.' class="rsvpcalendar_buttons"> <a href="%s" target="_blank">Google Calendar</a> | <a href="%s">Outlook/iCal</a></div>', esc_url( rsvpmaker_to_gcal( $post, $post->date, $post->enddate ) ), esc_url( $permalink . $j . 'ical=1' ) );
		} else {
			$output = sprintf( '<div '.$style.' class="rsvpcalendar_buttons"><a href="%s" target="_blank" title="%s"><img src="%s" border="0" width="25" height="25" /></a>&nbsp;<a href="%s" title="%s"><img src="%s"  border="0" width="28" height="25" /></a></div>', esc_url( rsvpmaker_to_gcal( $post, $post->date, $post->enddate ) ), esc_attr( esc_html__( 'Add to Google Calendar', 'rsvpmaker' ) ), esc_url( plugins_url( 'rsvpmaker/button_gc.gif' ) ), esc_url( $permalink . $j . 'ical=1' ), esc_attr( esc_html__( 'Add to Outlook/iCal', 'rsvpmaker' ) ), esc_url( plugins_url( 'rsvpmaker/button_ical.gif' ) ) );
		}
		return $output;
	}
	elseif('tz_convert' == $atts['show']) {
		$output = '';
		if ( rsvpmaker_is_email_context() ) {
			$tzbutton = sprintf( ' | <a href="%s">%s</a>', esc_url_raw( add_query_arg( 'tz', $post_id, get_permalink( $post_id ) ) ), esc_html__( 'Show in My Time Zone', 'rsvpmaker' ) );

		} 
		elseif(isset($atts['editor']))
			$tzbutton = '<a href="#">Show in My Time Zone</a>';
		else {

			$atts['time'] = $post->date;
			if ( ! empty( $post->display_type ) ) {
				$atts['end'] = $post->enddate;
			}
			$atts['abbrev'] = rsvpmaker_date('T',$t);
			$atts['timezone'] = $post->timezone;
			$tzbutton = rsvpmaker_timezone_converter( $atts );
		}
		$output .= '<div><span id="timezone_converted' . esc_attr( $post_id ) . '"></span><span id="extra_timezone_converted' . esc_attr( $post_id ) . '"></span></div>';
		$output .= '<div class="tz_button" '.$style.'>' . $tzbutton . '</div>';
		return $output;
	}
}

function rsvpmaker_hide_time_posted( $time ) {

	global $post;

	if (( $post->post_type == 'rsvpmaker' ) || ( $post->post_type == 'rsvpmaker_template' )) {

		return '';
	}

	return $time;

}

add_filter( 'the_time', 'rsvpmaker_hide_time_posted', 20 );

function rsvpmaker_get_the_archive_title( $title ) {
	global $post;
	if ( isset($post->post_type) && ($post->post_type == 'rsvpmaker') ) {
		if ( is_single() ) {
			return '';
		} else {
			return  esc_html__( 'Event Listings', 'rsvpmaker' );
		}
	}
	return $title;
}

add_filter( 'get_the_archive_title', 'rsvpmaker_get_the_archive_title', 20 );

function rsvpmaker_form( $atts = array(), $form_content = '' ) {
	global $post, $showbutton;
	$showbutton = false;
	$output     = '';
	$backup     = $post;
	if ( is_object( $atts ) ) {
		$post = $atts;
	} elseif ( ! empty( $atts['post_id'] ) ) {
		$post = get_post( $atts['post_id'] );
	}
	if ( isset($post->ID) ) {
		$output = rsvpmaker_event_content( $form_content, true ) . rsvp_form_jquery();
	}
	$post = $backup;
	return $output;
}

function rsvpmaker_daily_schedule( $atts ) {
	global $rsvp_options, $post, $wp_query;
	$backup      = $wp_query;
	$output      = '';
	$last        = '';
	$start_limit = $end_limit = 0;
	if ( isset( $atts['start'] ) ) {
		$start_limit = rsvpmaker_strtotime( $atts['start'] );
	}
	if ( isset( $atts['end'] ) ) {
		$end_limit = rsvpmaker_strtotime( $atts['end'] );
	}
	$atts['limit'] = ( empty( $atts['limit'] ) ) ? 50 : (int) $atts['limit'];

	$wp_query = rsvpmaker_upcoming_query( $atts );

	// $future = $wp_query->get_posts();
	$count = 0;
	while ( have_posts() ) :
		the_post();
		$event       = $post;
		$time_format = $rsvp_options['time_format'];
		if ( ! empty( $atts['convert_tz'] ) && ! strpos( $time_format, 'T' ) ) {
			$time_format .= ' T';
		}
		if ( isset( $_GET['debug'] ) ) {
			printf( '<p>%s %s %s</p>',  esc_html( $event->post_title ),  esc_html( $event->datetime ),  esc_html( $event->ts_start ) );
		}

		$t = $event->ts_start;

		if ( $start_limit && ( $t < $start_limit ) ) {
			continue;
		}
		if ( $end_limit && ( $t > $end_limit ) ) {
			continue;
		}
		$terms = get_the_terms( $event->ID, 'rsvpmaker-type' );

		$wrapclass = '';

		$termslugs = array();

		$term_links = array();

		if ( $terms ) {

			foreach ( $terms as $term ) {

				$wrapclass .= ' ' . $term->slug;

				$termslugs[] = $term->slug;

				$term_links[] = '<a href="' . esc_attr( get_term_link( $term->slug, 'rsvpmaker-type' ) ) . '">' . $term->name . '</a>';
			}
		}

		$termline = '<p class="daily-schedule-event-types">'. wp_kses_post( implode( ', ', $term_links ) ) . '</p>';

		if ( !empty( $atts['type'] ) && ! in_array( $atts['type'], $termslugs ) ) {

			continue;
		}

		$day = rsvpmaker_date( $rsvp_options['long_date'], (int) $event->ts_start );

		if ( $day != $last ) {

			$output .= sprintf( '<h3 class="rsvpmaker_schedule_date">%s</h3>', $day );
		}

		$last = $day;

		if ( $event->display_type == 'set' ) {

			$end = ' - <span class="tz-convert">' . rsvpmaker_date( $time_format, (int) $event->ts_end ) . '</span>';

		} else {
			$end = '';
		}

		$eventcontent = '<h3 class="rsvpmaker-schedule-headline"><span class="rsvpmaker_schedule_time tz-convert">' . rsvpmaker_date( $time_format, $t ) . '</span>' .  $end;

		$eventcontent .= ' <span class="rsvpmaker-schedule-title"><a href="' . esc_url( get_permalink( $event->ID ) ) . '">' .  esc_html( $event->post_title ) . '</a></span></h3>';

		if ( ! empty( $atts['convert_tz'] ) ) {

			$atts['time'] = $event->datetime;

			if ( ! empty( $event->display_type ) ) {

				$atts['end'] = $event->enddate;
			}
			if($count)
				$atts['nofluxbutton'] = 1;
			$count++;

			$eventcontent .= rsvpmaker_timezone_converter( $atts );

		}

		$eventcontent .= get_the_content('Read More',false,$event);

		$output .= '<div class="rsvpmaker-schedule-item' . $wrapclass . '">' . "\n" . $eventcontent . $termline . "\n" . '</div>';

	endwhile;

		// }

	$output = '<div class="rsvpmaker-schedule">' . "\n" . $output . "\n</div>";
	$wp_query = $backup;

	return $output;

}
function rsvpmaker_embed_dateblock( $atts ) {

	$d = rsvp_date_block( $atts['post_id'], get_post_custom( $atts['post_id'] ) );

	return $d['dateblock'];

}

function rsvp_date_block_email( $post_id ) {

	global $rsvp_options;
	global $last_time;
	global $post;
	$post = get_post($post_id);

	$custom_fields = get_post_custom( $post_id );
	$time_format = ' '.$rsvp_options['time_format'];
	$dur = $tzbutton = '';
	$firstrow = array();

	if ( ! strpos( $time_format, 'T' ) && isset( $custom_fields['_add_timezone'][0] ) && $custom_fields['_add_timezone'][0] ) {
		$time_format .= ' T';
	}

	$permalink = get_permalink( $post_id );
	$event = get_rsvpmaker_event($post_id);
	$dateblock = '<!-- wp:paragraph -->'."\n<p><strong>";
	$t = $event->ts_start;
	$dateblock .= mb_convert_encoding( rsvpmaker_date( $rsvp_options['long_date'], $t ), 'UTF-8' );

			if ( $event->display_type == 'set' ) {
				$tzcode = strpos( $time_format, 'T' );

				if ( $tzcode ) {

					$time_format = str_replace( 'T', '', $time_format );
				}

				$dateblock .= rsvpmaker_date( $time_format, $event->ts_start );

				$dateblock .= ' ' . esc_html__( 'to', 'rsvpmaker' ) . ' ' . rsvpmaker_date( $time_format, $event->ts_end );

				if ( $tzcode ) {

					$dateblock .= ' ' . rsvpmaker_date( 'T', $t );
				}

			} elseif ( ( $event->display_type != 'allday' ) && ! strpos( $event->display_type, '|' ) ) {
				$dateblock .= rsvpmaker_date( ' ' . $time_format, $t );
			}
			$dateblock .= '</strong></p>'."\n<!-- /wp:paragraph -->\n\n";
			$tzbutton = ( isset( $custom_fields['_convert_timezone'][0] ) && $custom_fields['_convert_timezone'][0] ) ? sprintf( ' | <a href="%s">%s</a>', esc_url( add_query_arg( 'tz', $post_id, get_permalink( $post_id ) ) ), esc_html__( 'Show in My Time Zone', 'rsvpmaker' ) ) : '';
			$dateblock .= "<!-- wp:paragraph -->\n<p>";
			$end_time = $event->enddate;
			$j = ( strpos( $permalink, '?' ) ) ? '&amp;' : '?';
			$dateblock .= sprintf( '<a href="%s" target="_blank">Google Calendar</a> | <a href="%s">Outlook/iCal</a> %s', rsvpmaker_to_gcal( $post, $event->date, $event->enddate ), $permalink . $j . 'ical=1', $tzbutton );
			$dateblock .= '</p>'."\n<!-- /wp:paragraph -->\n\n";
		return $dateblock;
}
function rsvp_date_block( $post_id, $custom_fields = array(), $top = true ) {

	global $rsvp_options;

	global $last_time;

	global $post;

	if ( is_admin() ) {

		return;
	}

	if ( empty( $post_id ) ) {
		$post_id = $post->ID;
	}

	$time_format = ' '.$rsvp_options['time_format'];

	$dur = $tzbutton = '';

	$firstrow = array();

	if ( ! strpos( $time_format, 'T' ) && isset( $custom_fields['_add_timezone'][0] ) && $custom_fields['_add_timezone'][0] ) {
		$time_format .= ' T';
	}

	$permalink = get_permalink( $post_id );

	if ( rsvpmaker_is_template( $post->ID ) ) {

		$sked = rsvpmaker_get_template_sked( $post->ID );

		// backward compatability

		if ( is_array( $sked['week'] ) ) {

				$weeks = $sked['week'];

				$dows = $sked['dayofweek'];

		} else {

				$weeks = array();

				$dows = array();

				$weeks[0] = $sked['week'];

				$dows[0] = ( empty( $sked['dayofweek'] ) ) ? 0 : $sked['dayofweek'];

		}

		$dayarray = array( esc_html__( 'Sunday', 'rsvpmaker' ), esc_html__( 'Monday', 'rsvpmaker' ), esc_html__( 'Tuesday', 'rsvpmaker' ), esc_html__( 'Wednesday', 'rsvpmaker' ), esc_html__( 'Thursday', 'rsvpmaker' ), esc_html__( 'Friday', 'rsvpmaker' ), esc_html__( 'Saturday', 'rsvpmaker' ) );

		$weekarray = array( esc_html__( 'Varies', 'rsvpmaker' ), esc_html__( 'First', 'rsvpmaker' ), esc_html__( 'Second', 'rsvpmaker' ), esc_html__( 'Third', 'rsvpmaker' ), esc_html__( 'Fourth', 'rsvpmaker' ), esc_html__( 'Last', 'rsvpmaker' ), esc_html__( 'Every', 'rsvpmaker' ), esc_html__( 'Fifth', 'rsvpmaker' ) );

		if ( ! isset( $weeks[0] ) || (int) $weeks[0] == 0 ) {

			$s = esc_html__( 'Schedule Varies', 'rsvpmaker' );

		} else {

			foreach ( $weeks as $week ) {

				if ( empty( $s ) ) {

					$s = '';

				} else {
					$s .= '/ ';
				}

				$s .= $weekarray[ (int) $week ] . ' ';

			}

			foreach ( $dows as $dow ) {

				$s .= $dayarray[ (int) $dow ] . ' ';
			}
		}

		$t = rsvpmaker_mktime( $sked['hour'], $sked['minutes'], 0, date( 'n' ), date( 'j' ), date( 'Y' ) );

		$dateblock = $s . ' ' . rsvpmaker_date( $rsvp_options['time_format'], $t );

		$dateblock .= '<div id="startdate' . $post_id . '" itemprop="startDate" datetime="' . date( 'c', $t ) . '"></div>';

		if ( current_user_can( 'edit_rsvpmakers' ) ) {

			$dateblock .= sprintf( '<br /><a href="%s">%s</a>', admin_url( 'edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t=' . $post_id ), esc_html__( 'Create/update events from template', 'rsvpmaker' ) );
		}
	}
	elseif ( $event = get_rsvpmaker_event($post_id) ) {
		$event_display_type = isset( $event->display_type ) ? $event->display_type : '';
		$event_enddate      = isset( $event->enddate ) ? $event->enddate : '';
		if(!isset($event->display_type)){
		}
		$dateblock = '<span class="rsvp_date_block"></span>';

		global $last_time;

			$last_time = $t = $event->ts_start;

			$dateblock .= '<div id="startdate' . esc_attr( $post_id ) . '" itemprop="startDate" datetime="' . date( 'c', $t ) . '"></div>';

			$dateblock .= mb_convert_encoding( rsvpmaker_date( $rsvp_options['long_date'], $t ), 'UTF-8' );
			if ( !empty($event_display_type) && $event_display_type == 'none' ) {
				return '';
			}
			elseif ( !empty($event_display_type) && $event_display_type == 'set' ) {
				$tzcode = strpos( $time_format, 'T' );

				if ( $tzcode ) {
					$time_format = str_replace( 'T', '', $time_format );
				}

				$dateblock .= '<span class="time">' . rsvpmaker_date( $time_format, $event->ts_start, $event->timezone );

				$dateblock .= ' ' . esc_html__( 'to', 'rsvpmaker' ) . ' ' . rsvpmaker_date( $time_format, $event->ts_end, $event->timezone ) . '</span>';

				if ( $tzcode ) {
					$dateblock .= ' ' . rsvpmaker_date( 'T', $t, $event->timezone );
				}

				$dateblock .= '</span>';

			} elseif ( empty($event_display_type) || ( !empty($event_display_type) && $event_display_type != 'allday' ) && ! strpos( $event_display_type, '|' ) ) {

				$dateblock .= '<span class="time">' . rsvpmaker_date( ' ' . $time_format, $t ) . '</span>';

			}

			if ( $top && isset( $custom_fields['_convert_timezone'][0] ) && $custom_fields['_convert_timezone'][0] ) {

				if ( rsvpmaker_is_email_context() ) {
					$tzbutton = sprintf( '| <a href="%s">%s</a>', esc_url_raw( add_query_arg( 'tz', $post_id, get_permalink( $post->ID ) ) ), esc_html__( 'Show in My Time Zone', 'rsvpmaker' ) );
				} else {
					$atts['time'] = $event->date;

					if ( $event_display_type == 'set' ) {
						$atts['end'] = $event_enddate;
					}

					$tzbutton = rsvpmaker_timezone_converter( $atts );
				}
			}
			$dateblock .= '<div><span id="timezone_converted' . esc_attr( $post_id ) . '"></span><span id="extra_timezone_converted' . esc_attr( $post_id ) . '"></span></div></div>';
		// gcal link

		if ( ( ( ! empty( $rsvp_options['calendar_icons'] ) && ! isset( $custom_fields['_calendar_icons'][0] ) ) || ! empty( $custom_fields['_calendar_icons'][0] ) ) ) {
			$end_time = ! empty( $event_enddate ) ? $event_enddate : null;
			$j = ( strpos( $permalink, '?' ) ) ? '&' : '?';
			if ( rsvpmaker_is_email_context() ) {
				$dateblock .= sprintf( '<div class="rsvpcalendar_buttons"> <a href="%s" target="_blank">Google Calendar</a> | <a href="%s">Outlook/iCal</a> %s</div>', esc_url( rsvpmaker_to_gcal( $post, $event->date, $event_enddate ) ), esc_url( $permalink . $j . 'ical=1' ), $tzbutton );
			} else {
				$dateblock .= sprintf( '<div class="rsvpcalendar_buttons"><a href="%s" target="_blank" title="%s"><img src="%s" border="0" width="25" height="25" /></a>&nbsp;<a href="%s" title="%s"><img src="%s"  border="0" width="28" height="25" /></a> %s</div>', esc_url( rsvpmaker_to_gcal( $post, $event->date, $event_enddate ) ), esc_attr( esc_html__( 'Add to Google Calendar', 'rsvpmaker' ) ), esc_url( plugins_url( 'rsvpmaker/button_gc.gif' ) ), esc_url( $permalink . $j . 'ical=1' ), esc_attr( esc_html__( 'Add to Outlook/iCal', 'rsvpmaker' ) ), esc_url( plugins_url( 'rsvpmaker/button_ical.gif' ) ), $tzbutton );
			}
		} elseif ( ! empty( $custom_fields['_convert_timezone'][0] ) ) { // convert button without calendar icons
			$dateblock .= '<div class="rsvpcalendar_buttons">' . $tzbutton . '</div>';
		}
	}  else // no dates, no sked, maybe this is an agenda or a landing page

	{

		return array(
			'dateblock' => '',
			'dur'       => null,
			'last_time' => null,
		);

	}

	return array(
		'dateblock' => $dateblock,
		'dur'       => empty($event) ? null : $event_display_type,
		'last_time' => $last_time,
		'firstrow'  => $firstrow,
	);

}
function future_rsvp_links( $atts = array() ) {

	global $rsvp_options;
	$skipfirst = (!empty( $atts['skipfirst'] ) && 'false' !== $atts['skipfirst'] && '0' !== $atts['skipfirst']);
	$rsvp_only = ! isset( $atts['rsvp_only'] ) || (!empty( $atts['rsvp_only'] ) && 'false' !== $atts['rsvp_only'] && '0' !== $atts['rsvp_only']);

	if ( isset( $atts['limit'] ) ) {
		$atts['posts_per_page'] = $atts['limit'];
	}

	if ( isset( $atts['posts_per_page'] ) && ! isset( $atts['limit'] ) ) {
		$atts['limit'] = $atts['posts_per_page'];
	}

	if ( ! isset( $atts['posts_per_page'] ) ) {
		$atts['posts_per_page'] = 5;
	}

	if ( ! isset( $atts['date_format'] ) ) {
		$atts['date_format'] = $rsvp_options['long_date'];
	}

	if ( ! isset( $atts['time'] ) ) {
		$atts['time'] = 1;
	}

	if ( $skipfirst && $atts['posts_per_page'] > 0 ) {
		$atts['posts_per_page'] = (int) $atts['posts_per_page'] + 1;
	}

	if ( $rsvp_only ) {
		$atts['meta_key']   = '_rsvp_on';
		$atts['meta_value'] = '1';
	}

	$events = rsvpmaker_upcoming_data( $atts );

	if ( empty( $events ) ) {
		return;
	}

	if($skipfirst)
		array_shift($events);

	$output = '<ul>';
	$date_format = $atts['date_format'];
	if ( ! empty( $atts['time'] ) ) {
		$date_format .= ' ' . $rsvp_options['time_format'];
	}
	foreach ( $events as $index => $event ) {

		$url = (isset($atts['server'])) ? '#rsvpnow' : get_permalink( $event->ID ) . '#rsvpnow';

		$datetime = rsvpmaker_date( $date_format, $event->ts_start );
		$output .= sprintf( '<li><a href="%s">%s', esc_url_raw( $url ),  esc_html( $event->post_title . ' ' . $datetime ) );
if(!empty($atts['featured_image']) && has_post_thumbnail($event->ID)) {
	$output .= '<div class="rsvpmaker-featured-image">';
	$output .= get_the_post_thumbnail($event->ID, $atts['featured_image']);
	$output .= '</div>';
}
	$output .= '</a></li>';
		$event->post_content = '';

	}

	$output .= '</ul>';

	return $output;
}

add_shortcode( 'future_rsvp_links', 'future_rsvp_links' );
add_action( 'wp_footer', 'rsvpmaker_timezone_footer' );

function rsvpmaker_timezone_converter( $atts ) {
	global $post;
	$tz_url = add_query_arg( 'tz', $post->ID, get_permalink( $post->ID ) );

	$post_id = ( empty( $post->ID ) ) ? 0 : $post->ID;
	if ( ! isset( $atts['time'] ) ) {
		return;
	}
	$abbrev = (isset($atts['abbrev'])) ? $atts['abbrev'] : '';
	$server_timezone = (isset($atts['timezone'])) ? $atts['timezone'] : rsvpmaker_get_timezone_string();
	$time            = $atts['time'];
	$id              = 'convert' . strtotime( $time ) . rand();
	$end             = ( isset( $atts['end'] ) ) ? $atts['end'] : '';
	$format          = ( isset( $atts['format'] ) ) ? $atts['format'] : '';
	$nofluxbutton = (isset($atts['nofluxbutton'])) ? ' data-nofluxbutton="1" ' : '';
	return sprintf( '<div class="tz_converter" id="%s" data-post_id="%d" data-time="%s" data-end="%s" data-format="%s" data-server_timezone="%s" data-timezone_abbrev="%s" data-tz_url="%s" %s></div>', esc_attr( $id ), esc_attr( $post_id ), esc_attr( $time ), esc_attr( $end ), esc_attr( $format ), esc_attr( $server_timezone ), esc_attr($abbrev), esc_attr($tz_url), $nofluxbutton );
}

add_shortcode( 'timezone_converter', 'rsvpmaker_timezone_converter' );

function rsvpmaker_404_message ($args) {
	global $wp_query;
	if(isset($wp_query->query['rsvpmaker-type'])) {
		echo '<p><strong>' .  esc_html( esc_html__('For an event category lookup, this may simply mean there is no currently scheduled event in this category','rsvpmaker') ) . '</strong></p>';
	}
}

add_action('pre_get_search_form','rsvpmaker_404_message');



add_filter('pre_render_block','rsvpmaker_query_loop_filter',10,2);

add_action('pre_get_posts','rsvpmaker_pre_get_posts');

function rsvpmaker_is_loop_namespace( $namespace ) {
	if ( empty( $namespace ) ) {
		return false;
	}
	return ( false !== strpos( $namespace, 'rsvpmaker' ) && false !== strpos( $namespace, 'loop' ) );
}

function rsvpmaker_first_post_id_from_query_loop_content( $block_content ) {
	if ( empty( $block_content ) || ! is_string( $block_content ) ) {
		return 0;
	}
	if ( preg_match( '/(?:^|\s)post-(\d+)(?:\s|")/', $block_content, $matches ) ) {
		return intval( $matches[1] );
	}
	return 0;
}

function rsvpmaker_add_expire_after_end_data_attrs_to_query_loop( $block_content, $parsed_block, $block = null ) {
	if ( empty( $block_content ) || ! is_array( $parsed_block ) ) {
		return $block_content;
	}

	if ( isset( $_GET['cm'] ) ) {
		return $block_content;
	}

	$namespace = isset( $parsed_block['attrs']['namespace'] ) ? $parsed_block['attrs']['namespace'] : '';
	if ( ! rsvpmaker_is_loop_namespace( $namespace ) ) {
		return $block_content;
	}

	$query_attrs      = isset( $parsed_block['attrs']['query'] ) && is_array( $parsed_block['attrs']['query'] ) ? $parsed_block['attrs']['query'] : array();
	$expire_after_end = ! empty( $query_attrs['expireAfterEnd'] ) && 'false' !== $query_attrs['expireAfterEnd'] && '0' !== $query_attrs['expireAfterEnd'];
	if ( ! $expire_after_end ) {
		return $block_content;
	}

	$first_ts_end = 0;
	$post_id      = rsvpmaker_first_post_id_from_query_loop_content( $block_content );
	if ( $post_id ) {
		$event = get_rsvpmaker_event( $post_id );
		if ( $event && isset( $event->ts_end ) ) {
			$first_ts_end = intval( $event->ts_end );
		}
	}

	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $block_content;
	}
	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( ! $processor->next_tag() ) {
		return $block_content;
	}
	$processor->set_attribute( 'data-rsvpmaker-expire-after-end', '1' );
	if ( $first_ts_end > 0 ) {
		$processor->set_attribute( 'data-rsvpmaker-first-ts-end', strval( $first_ts_end ) );
	}
	return $processor->get_updated_html();
}
add_filter( 'render_block_core/query', 'rsvpmaker_add_expire_after_end_data_attrs_to_query_loop', 10, 3 );

function rsvpmaker_pre_get_posts($query) {
	if(isset($query->query['post_type']) && $query->query['post_type'] == 'rsvpmaker') {
		if(isset($_GET['excludeType']))
			$query->query['excludeType'] = sanitize_text_field(wp_unslash($_GET['excludeType']));
		if(!empty($query->query['excludeType'])) {
		$tax_query = array('taxonomy' => 'rsvpmaker-type',
		'field'    => 'slug',
		'terms'    => [ $query->query['excludeType'] ],
		'operator' => 'NOT IN');
		$query->tax_query->queries[] = $tax_query;
		$query->query_vars['tax_query'] = $query->tax_query->queries;
		$query->set('tax_query',$query->tax_query->queries);
		}
	}
}

function rsvpmaker_query_loop_filter($pre_render, $parsed_block) {
	global $wp_query, $newqueryargs, $rsvpmakers_displayed;
	if ( isset( $parsed_block['attrs']['namespace'] ) && rsvpmaker_is_loop_namespace( $parsed_block['attrs']['namespace'] ) ) {
		if(empty($parsed_block['attrs']['query']['eventOrder']) && empty($parsed_block['attrs']['query']['excludeType']) && empty($parsed_block['attrs']['query']['expireAfterEnd']) && empty($parsed_block['attrs']['query']['rsvp_only']))
			{
				return $pre_render;
			}
		$newqueryargs['eventOrder'] = (empty($parsed_block['attrs']['query']['eventOrder'])) ? 'future' : $parsed_block['attrs']['query']['eventOrder'];
		$newqueryargs['excludeType'] = (empty($parsed_block['attrs']['query']['excludeType'])) ? '' : $parsed_block['attrs']['query']['excludeType'];
		$expire_after_end = ! empty( $parsed_block['attrs']['query']['expireAfterEnd'] ) && 'false' !== $parsed_block['attrs']['query']['expireAfterEnd'] && '0' !== $parsed_block['attrs']['query']['expireAfterEnd'];
		if ( $expire_after_end ) {
			$newqueryargs['expireAfterEnd'] = true;
		}
		// Convert rsvp_only to meta_key/meta_value for WP_Query
		$rsvp_only = false;
		if ( isset( $parsed_block['attrs']['rsvp_only'] ) ) {
			$rsvp_only = ! empty( $parsed_block['attrs']['rsvp_only'] ) && 'false' !== $parsed_block['attrs']['rsvp_only'] && '0' !== $parsed_block['attrs']['rsvp_only'];
		} elseif ( isset( $parsed_block['attrs']['query']['rsvp_only'] ) ) {
			$rsvp_only = ! empty( $parsed_block['attrs']['query']['rsvp_only'] ) && 'false' !== $parsed_block['attrs']['query']['rsvp_only'] && '0' !== $parsed_block['attrs']['query']['rsvp_only'];
		}
		if( $rsvp_only ) {
			$newqueryargs['meta_key'] = '_rsvp_on';
			$newqueryargs['meta_value'] = 1;
		}
		// Hijack the global query. It's a hack, but it works.
		if ( isset( $parsed_block['attrs']['query']['inherit'] ) && true === $parsed_block['attrs']['query']['inherit'] ) {
			$query_args = array_merge(
				$wp_query->query_vars,
				$newqueryargs
			);
			//mail('d@cc.com','new query args',var_export($query_args,true));
			$wp_query = new WP_Query( $query_args  );
		}
	}
	return $pre_render;
}

// Global filter for query_loop_block_query_vars to handle rsvp_only in editor previews and frontend
function rsvpmaker_apply_query_loop_filters( $default_query, $block ) {
	// Only modify RSVPMaker query loops.
	$post_type = isset( $default_query['post_type'] ) ? $default_query['post_type'] : '';
	$is_rsvpmaker_post_type = ( 'rsvpmaker' === $post_type ) || ( is_array( $post_type ) && in_array( 'rsvpmaker', $post_type, true ) );
	if ( ! $is_rsvpmaker_post_type ) {
		return $default_query;
	}

	$parsed_attrs = array();
	$parsed_query = array();
	$block_query  = array();

	// Handle both WP_Block object and array-style block data across WordPress versions/contexts.
	if ( is_object( $block ) ) {
		if ( isset( $block->parsed_block['attrs'] ) && is_array( $block->parsed_block['attrs'] ) ) {
			$parsed_attrs = $block->parsed_block['attrs'];
		}
		if ( isset( $block->context['query'] ) && is_array( $block->context['query'] ) ) {
			$block_query = $block->context['query'];
		}
	} elseif ( is_array( $block ) ) {
		if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			$parsed_attrs = $block['attrs'];
		}
		if ( isset( $block['context']['query'] ) && is_array( $block['context']['query'] ) ) {
			$block_query = $block['context']['query'];
		}
	}

	if ( isset( $parsed_attrs['query'] ) && is_array( $parsed_attrs['query'] ) ) {
		$parsed_query = $parsed_attrs['query'];
	}

	$newqueryargs = array();

	$event_order = ! empty( $parsed_query['eventOrder'] ) ? $parsed_query['eventOrder'] : ( ! empty( $block_query['eventOrder'] ) ? $block_query['eventOrder'] : ( isset( $default_query['eventOrder'] ) ? $default_query['eventOrder'] : '' ) );
	if ( ! empty( $event_order ) ) {
		$newqueryargs['eventOrder'] = $event_order;
	}

	$exclude_type = ! empty( $parsed_query['excludeType'] ) ? $parsed_query['excludeType'] : ( ! empty( $block_query['excludeType'] ) ? $block_query['excludeType'] : ( isset( $default_query['excludeType'] ) ? $default_query['excludeType'] : '' ) );
	if ( ! empty( $exclude_type ) ) {
		$newqueryargs['excludeType'] = $exclude_type;
	}

	$expire_after_end = ! empty( $parsed_query['expireAfterEnd'] ) ? $parsed_query['expireAfterEnd'] : ( ! empty( $block_query['expireAfterEnd'] ) ? $block_query['expireAfterEnd'] : ( isset( $default_query['expireAfterEnd'] ) ? $default_query['expireAfterEnd'] : false ) );
	if ( ! empty( $expire_after_end ) && 'false' !== $expire_after_end && '0' !== $expire_after_end ) {
		$newqueryargs['expireAfterEnd'] = true;
	}

	$rsvp_only = false;
	if ( isset( $parsed_attrs['rsvp_only'] ) ) {
		$rsvp_only = ! empty( $parsed_attrs['rsvp_only'] ) && 'false' !== $parsed_attrs['rsvp_only'] && '0' !== $parsed_attrs['rsvp_only'];
	} elseif ( isset( $parsed_query['rsvp_only'] ) ) {
		$rsvp_only = ! empty( $parsed_query['rsvp_only'] ) && 'false' !== $parsed_query['rsvp_only'] && '0' !== $parsed_query['rsvp_only'];
	} elseif ( isset( $block_query['rsvp_only'] ) ) {
		$rsvp_only = ! empty( $block_query['rsvp_only'] ) && 'false' !== $block_query['rsvp_only'] && '0' !== $block_query['rsvp_only'];
	} elseif ( isset( $default_query['rsvp_only'] ) ) {
		$rsvp_only = ! empty( $default_query['rsvp_only'] ) && 'false' !== $default_query['rsvp_only'] && '0' !== $default_query['rsvp_only'];
	}
	if ( $rsvp_only ) {
		// Convert rsvp_only flag to a concrete meta_query clause.
		$meta_query = isset( $default_query['meta_query'] ) && is_array( $default_query['meta_query'] ) ? $default_query['meta_query'] : array();
		$meta_query[] = array(
			'key'   => '_rsvp_on',
			'value' => 1,
		);
		$newqueryargs['meta_query'] = $meta_query;
	}

	if ( empty( $newqueryargs ) ) {
		return $default_query;
	}

	$modified_query = array_merge(
		$default_query,
		$newqueryargs
	);
	return $modified_query;
}
add_filter( 'query_loop_block_query_vars', 'rsvpmaker_apply_query_loop_filters', 10, 2 );

function get_rsvpmaker_multiple_event_page() {
	$id = intval(get_option('rsvpmaker_multiple_event_page'));
	if($id) {
		$page = get_post($id);
		if(!$page)
			{
				$id = wp_insert_post(array('post_title'=>__('Multiple Event Registration','rsvpmaker'),'post_type'=>'rsvpmaker_form','post_status'=>'publish'));
			}
	}
	else
		$id = wp_insert_post(array('post_title'=>__('Multiple Event Registration','rsvpmaker'),'post_type'=>'rsvpmaker_form','post_status'=>'publish'));
	update_option('rsvpmaker_multiple_event_page',$id);
	return $id;
}

add_shortcode('rsvpmaker_multi_event','rsvpmaker_multi_event');
function rsvpmaker_multi_event($atts = array()) {
	global $rsvp_options;
	$eventcount = empty($atts['eventcount']) ? 4 : intval($atts['eventcount']);
	if(empty($atts['discount_amount']) || empty($atts['coupon_code']) || empty($atts['full_price']))
		return '<p>Error: you must specify a discount (percent or amount), the full price, and a coupon code</p>';
	if(empty($atts['discount_method']))
		$atts['discount_method'] = 'percent';
	$starting_price = $price = $atts['full_price'] * $eventcount;
	$price = ('percent' == $atts['discount_method']) ? ($price - ($price * ($atts['discount_amount'] / 100))) : ($price - $atts['discount_amount']);
	$currency = ( empty( $rsvp_options['paypal_currency'] ) ) ? 'usd' : strtolower( $rsvp_options['paypal_currency'] );
	if ( $currency == 'usd' ) {
		$currency = '$';
	} elseif ( $currency == 'eur' ) {
		$currency = '€';
	}
	else {
		$currency = strtoupper($currency).' ';
	}
	ob_start();
	global $rsvp_options, $blanks_allowed;
	$blanks_allowed = 10000000;
	$page_id = get_rsvpmaker_multiple_event_page();
	$future_events = rsvpmaker_get_future_events(20);//$atts);
	$futurecount = count($future_events);
	if($futurecount < $eventcount)
		return '<p>Offer expired</p>';
	$options = '<option>Choose Event</option>';
	$default_option = [];
	foreach($future_events as $event) {
		$capacity = rsvpmaker_check_availability($event->ID);
		$capacity_note = is_numeric($capacity) ? sprintf(' (%s available)', $capacity) : '';
		if(isset($atts['excludebyname']) && strpos($event->post_title,$atts['excludebyname']))
			continue;
		$option = sprintf('<option value="%d">%s %s %s</option>',$event->ID,$event->post_title,rsvpmaker_date($rsvp_options['long_date'], $event->ts_start),$capacity_note);	
		$options .= $option;
		$default_option[] = $option;
	}
	printf('<p>Multi-event discount: %s%s per person for %d events). Full price: %s%s per person.</p>',  esc_html( $currency ), number_format($price,2,$rsvp_options['currency_decimal'],$rsvp_options['currency_thousands']),  esc_html( $eventcount ),  esc_html( $currency ), number_format($starting_price,2,$rsvp_options['currency_decimal'],$rsvp_options['currency_thousands']));
	printf('<form id="rsvpform" method="post" action="%s">', esc_url( get_permalink($page_id) ));
	for($i = 0; $i < $futurecount; $i++) {
		if($i < $eventcount) {
		printf('<p>%d <select name="rsvpmultievent[]">%s</select></p>',  esc_html( $i+1 ), (!empty($atts['show_default']) && !empty($default_option[$i]) ? wp_kses($default_option[$i], dcarr_kses_form()): '') . wp_kses($options, dcarr_kses_form()) );
		}
		else {
		printf('<p class="multieventhide">%d <select name="rsvpmultievent[]">%s</select></p>',  esc_html( $i+1 ), (!empty($atts['show_default']) && !empty($default_option[$i]) ? wp_kses($default_option[$i], dcarr_kses_form()): '') . wp_kses($options, dcarr_kses_form()) );
		}
	}
	$addmore = sizeof($future_events) - $eventcount;
	if($addmore)
	printf('<div id="more_rsvp_events"></div><p><a href="#rsvpform" id="rsvp_more_events_click">%s</a></p>',  esc_html( esc_html__('Show more choices','rsvpmaker') ));
	rsvpmaker_basic_form( $rsvp_options['rsvp_form'] );
	printf('<input type="hidden" name="eventcount" value="%s" />', esc_attr( $eventcount ) );
	printf('<input type="hidden" name="discount_price" value="%s" />', esc_attr( $price / $eventcount ) );
	printf('<input type="hidden" name="coupon_code" value="%s" /><input type="hidden" name="multievent_discount_amount" value="%s" /><input type="hidden" name="full_price" value="%s" />', esc_attr( $atts['coupon_code'] ), esc_attr( floatval($atts['discount_amount']) ), esc_attr( floatval($atts['full_price']) ) );
	printf('<input type="hidden" name="multievent_discount_method" value="%s" />', esc_attr( $atts['discount_method'] ) );
?>
	<input type="submit" id="rsvpsubmit" style="<?php echo esc_attr(get_rsvp_submit_button_css()); ?>" name="Submit" value="<?php  esc_html_e( 'Submit', 'rsvpmaker' ); ?>" /> 
	</form>
	<?php
	echo wp_kses( rsvp_form_jquery(array('options'=>$options,'events_to_add'=>$addmore)), dcarr_kses_form() );
	return ob_get_clean();
}

// Restored for cross-plugin compatibility.
function get_rsvpmaker_archive_link( $page = 1 ) {

	$link = get_post_type_archive_link( 'rsvpmaker' );

	$link .= ( strpos( $link, '?' ) ) ? '&paged=' . $page : '?paged=' . $page;

	return $link;

}


// Restored for cross-plugin compatibility.
function rsvpmaker_template_fields( $select ) {
	$select .= ', tmeta.meta_value as sked';
	return $select;
}


// Restored for cross-plugin compatibility.
function rsvpmaker_template_join( $join ) {
	global $wpdb;
	return $join . " JOIN $wpdb->postmeta tmeta ON tmeta.post_id = $wpdb->posts.ID ";
}


// Restored for cross-plugin compatibility.
function rsvpmaker_template_orderby( $orderby ) {
	return ' post_title ';
}


// Restored for cross-plugin compatibility.
function rsvpmaker_template_where( $where ) {
	return " AND (tmeta.`meta_key` REGEXP '_sked_[A-Z].+' AND tmeta.meta_value)";
}


// Restored for cross-plugin compatibility.
function rsvp_report_this_post() {
	global $wpdb;
	global $rsvp_options;
	global $post;
	if ( empty( $post->ID ) ) {
		return;
	}

	$eventid = $post->ID;
	$o       = '<h2>' . esc_html__( 'RSVPs', 'rsvpmaker' ) . "</h2>\n";

	$sql = $wpdb->prepare("SELECT * FROM %i WHERE event=%d ORDER BY yesno DESC, last, first",$wpdb->prefix . "rsvpmaker",$eventid);
	$wpdb->show_errors();
	$results = $wpdb->get_results( $sql, ARRAY_A );
	if ( empty( $results ) ) {
		return $o . '<p>' . esc_html__( 'None', 'rsvpmaker' ) . '</p>';
	}
	ob_start();
	format_rsvp_details( $results, false );
	$o .= ob_get_clean();
	return $o;
}

function rsvpmaker_get_payment_details_html( $post, $rsvprow, $profile ) {
	global $rsvp_options;
	$payment_details = '';

	$details = rsvp_row_to_profile( $rsvprow );
	if ( ! rsvpmaker_event_has_pricing( $post->ID ) || empty( $details['fee_total'] ) ) {
		return $payment_details;
	}

	$rsvp_id = (int) $rsvprow['id'];
	$invoice_id = (int) get_post_meta( $post->ID, '_open_invoice_' . $rsvp_id, true );
	$paid = floatval( $details['amountpaid'] );
	$charge = floatval( $details['owed'] );

	if ( $invoice_id ) {
		update_post_meta( $post->ID, '_invoice_' . $rsvp_id, $charge );
	} else {
		$invoice_id = 'rsvp' . add_post_meta( $post->ID, '_invoice_' . $rsvp_id, $charge );
		add_post_meta( $post->ID, '_open_invoice_' . $rsvp_id, $invoice_id );
	}

	$payment_details .= '<div class="payment_details"><strong>' . esc_html__( 'Event Fees', 'rsvpmaker' ) . '</strong> <div class="payment_details_itemized">' . wp_kses_post( $details['payingfor'] ) . '</div></div>';
	$payment_details .= '<p><em>' . esc_html__( 'If you update your RSVP, your total will be recalculated and prior payments will be credited before showing any new balance due.', 'rsvpmaker' ) . '</em></p>';

	if ( $charge != $details['fee_total'] ) {
		$payment_details .= '<p><strong>' . esc_html__( 'Previously Paid', 'rsvpmaker' ) . ' ' . number_format( $paid, 2, $rsvp_options['currency_decimal'], $rsvp_options['currency_thousands'] ) . ' ' . $rsvp_options['paypal_currency'] . '</strong></p>';
		$payment_details .= '<p><strong>' . esc_html__( 'Balance Owed', 'rsvpmaker' ) . ' ' . number_format( $charge, 2, $rsvp_options['currency_decimal'], $rsvp_options['currency_thousands'] ) . ' ' . $rsvp_options['paypal_currency'] . '</strong></p>';
	}

	if ( $charge > 0 ) {
		$gateway = get_rsvpmaker_payment_gateway();
		if ( $gateway && $gateway != 'Cash or Custom' ) {
			$payment_details = '<p>To complete your registration, please pay now.</p><div id="rsvp_payment_details_prompt">' . $payment_details . '</div>';
		}

		$currency = get_post_meta( $post->ID, '_rsvp_currency', true );
		if ( empty( $currency ) ) {
			$currency = $rsvp_options['paypal_currency'];
		}

		if ( $gateway == 'Stripe' ) {
			$rsvprow['amount'] = $charge;
			$rsvprow['rsvp_id'] = $rsvp_id;
			$rsvprow['currency'] = strtolower( $currency );
			$payment_details .= rsvpmaker_to_stripe( $rsvprow );
		} elseif ( $gateway == 'Both Stripe and PayPal' ) {
			$rsvprow['amount'] = $charge;
			$rsvprow['rsvp_id'] = $rsvp_id;
			$rsvprow['currency'] = strtolower( $currency );
			$payment_details .= rsvpmaker_to_stripe( $rsvprow );
			$payment_details .= '<p>' . esc_html__( 'Credit card processing by Stripe', 'rsvpmaker' ) . '</p>';
			$payment_details .= '<p>' . esc_html__( 'Or pay with PayPal', 'rsvpmaker' ) . '</p>';
			$payment_details .= rsvpmaker_paypal_button( $charge, $currency, $post->post_title, array( 'rsvp' => $rsvp_id, 'event' => $post->ID, 'is_gift_certificate' => ! empty( $profile['is_gift_certificate'] ) ) );
		} elseif ( $gateway == 'Stripe via WP Simple Pay' ) {
			$payment_details .= '<p>' . do_shortcode( '[stripe amount="' . ( $charge * 100 ) . '" description="' . htmlentities( $post->post_title ) . ' ' .  esc_html( $details['payingfor'] ) . '" ]' ) . '</p>';
		} elseif ( $gateway == 'Cash or Custom' ) {
			ob_start();
			do_action( 'rsvpmaker_cash_or_custom', $charge, $invoice_id, $rsvp_id, $details, $profile, $post );
			$payment_details .= ob_get_clean();
		} elseif ( $gateway == 'PayPal REST API' ) {
			$payment_details .= rsvpmaker_paypal_button( $charge, $currency, $post->post_title, array( 'rsvp' => $rsvp_id, 'event' => $post->ID, 'is_gift_certificate' => ! empty( $profile['is_gift_certificate'] ) ) );
		}
	}

	return $payment_details;
}

function rsvpmaker_registration_saved_html( $event_id, $rsvp_id, $email = '' ) {
	global $wpdb;
	$post = get_post( (int) $event_id );
	if ( empty( $post ) ) {
		return '';
	}

	$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND event=%d', $wpdb->prefix . 'rsvpmaker', (int) $rsvp_id, (int) $event_id );
	if ( ! empty( $email ) ) {
		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND event=%d AND email=%s', $wpdb->prefix . 'rsvpmaker', (int) $rsvp_id, (int) $event_id, sanitize_email( $email ) );
	}
	$rsvprow = $wpdb->get_row( $sql, ARRAY_A );
	if ( empty( $rsvprow ) ) {
		return '';
	}

	$profile = rsvp_row_to_profile( $rsvprow );
	$payment_details = rsvpmaker_get_payment_details_html( $post, $rsvprow, $profile );
	$rsvp_confirm = rsvp_get_confirm( $post->ID );
	$rsvpconfirm = $rsvp_confirm . rsvpmaker_guestparty( (int) $rsvprow['id'], true );

	return '<div id="rsvpconfirm"><h3>' . esc_html__( 'Registration Saved', 'rsvpmaker' ) . "</h3>\n" . $payment_details . $rsvpconfirm . '</div>';
}


// Moved from rsvpmaker-util.php during cleanup
function rsvpmaker_event_content( $content, $formonly = false, $form = '' ) {
	global $wpdb, $post, $rsvp_options, $profile, $master_rsvp, $showbutton, $blanks_allowed, $email_context, $confirmed_content;
	$payment_details = '';
	
	if ( is_admin() && !isset($_GET['page']) ) { // || !in_the_loop()

		return $content;
	}
	
	// If the post is not an event, leave it alone

	if (empty($post->post_type) || ( $post->post_type != 'rsvpmaker' ) && ( $post->post_type != 'rsvpmaker_template' )) {
		return $content;
	}
	do_action('rsvpmaker_event_content_top_custom',$post->ID);
	$currency = ( empty( $rsvp_options['paypal_currency'] ) ) ? 'usd' : strtolower( $rsvp_options['paypal_currency'] );
	if ( $currency == 'usd' ) {
		$currency = '$';
	} elseif ( $currency == 'eur' ) {
		$currency = '€';
	}
	else {
		$currency = strtoupper($currency).' ';
	}

	$rsvpconfirm = $rsvp_confirm = '';

	$display = array();

	if ( post_password_required( $post ) ) {

		return $content;

	}

	global $custom_fields; // make this globally accessible

	$custom_fields = get_rsvpmaker_custom( $post->ID );

	$content = apply_filters( 'rsvpmaker_event_content_top', $content, $custom_fields );

	// if requiring passcode, check code (unless RSVP cookie is set)

	if ( isset( $custom_fields['_require_webinar_passcode'][0] ) && $custom_fields['_require_webinar_passcode'][0] && ! isset( $_COOKIE[ 'rsvp_for_' . $post->ID ] ) ) {

		$event_id = $custom_fields['_require_webinar_passcode'][0];

		if ( ! isset( $_GET['webinar'] ) ) {

			return rsvpmaker_replay_form( $custom_fields['_webinar_event_id'][0] );
		}

		$code = sanitize_text_field($_GET['webinar']);

		$required = $custom_fields['_require_webinar_passcode'][0];

		if ( $required != trim( $code ) ) {

			return rsvpmaker_replay_form( $custom_fields['_webinar_event_id'][0] );
		}
	}

	$permalink = get_permalink( $post->ID );

	if ( isset( $custom_fields['_rsvp_on'][0] ) ) {

		$rsvp_on = $custom_fields['_rsvp_on'][0];
	}

	if ( isset( $custom_fields['_rsvp_login_required'][0] ) ) {
		$login_required = $custom_fields['_rsvp_login_required'][0];
	}

	if ( isset( $custom_fields['_rsvp_to'][0] ) ) {

		$rsvp_to = $custom_fields['_rsvp_to'][0];
	}

	if ( isset( $custom_fields['_rsvp_max'][0] ) ) {

		$rsvp_max = $custom_fields['_rsvp_max'][0];
	}

	$rsvp_count = ( isset( $custom_fields['_rsvp_count'][0] ) && $custom_fields['_rsvp_count'][0] ) ? 1 : 0;

	$rsvp_show_attendees = ( isset( $custom_fields['_rsvp_show_attendees'][0] ) && $custom_fields['_rsvp_show_attendees'][0] ) ? $custom_fields['_rsvp_show_attendees'][0] : 0;

	if ( isset( $custom_fields['_rsvp_deadline'][0] ) && $custom_fields['_rsvp_deadline'][0] ) {

		$deadline = (int) $custom_fields['_rsvp_deadline'][0];
	}

	$rsvpstart = ( isset( $custom_fields['_rsvp_start'][0] ) && $custom_fields['_rsvp_start'][0] ) ? (int) $custom_fields['_rsvp_start'][0] : 0;
	$rsvpstart = apply_filters('rsvpstart',$rsvpstart);

	$rsvp_instructions = ( isset( $custom_fields['_rsvp_instructions'][0] ) ) ? $custom_fields['_rsvp_instructions'][0] : null;

	$rsvp_yesno = ( isset( $custom_fields['_rsvp_yesno'][0] ) ) ? $custom_fields['_rsvp_yesno'][0] : 1;

	$replay = ( isset( $custom_fields['_replay'][0] ) ) ? $custom_fields['_replay'][0] : null;

	$first = ( isset( $_GET['first'] ) ) ? sanitize_text_field($_GET['first']) : null;

	$last = ( isset( $_GET['last'] ) ) ? sanitize_text_field($_GET['last']) : null;

	$rsvprow = null;

	$e = get_rsvp_email();

	$rsvp_id = get_rsvp_id( $e );
	$rsvp_authorized = ( $rsvp_id && $e && rsvpmaker_can_modify_rsvp( $rsvp_id, $post->ID ) );
	if ( $rsvp_authorized ) {
		$sql = $wpdb->prepare("SELECT * FROM %i WHERE id=%d AND LOWER(email)=LOWER(%s) AND event=%d",$wpdb->prefix . "rsvpmaker",$rsvp_id,$e,$post->ID);
		$rsvprow = $wpdb->get_row( $sql, ARRAY_A );

		if(!$rsvprow) {
			$unp = rsvpmaker_check_unpaid($post->ID,$rsvp_id);
			$party_size = (is_array($unp)) ? sizeof($unp) : 0;
			//restore unpaid record as long as there is still room
			if($party_size && rsvpmaker_check_openings($post->ID, $party_size)) {
				foreach($unp as $restore) {
					$restore = (array) $restore;
					$wpdb->replace($wpdb->prefix.'rsvpmaker',$restore);
				}
				$rsvprow = (array) $unp[0];
				$time = rsvpmaker_strtotime('+10 minutes');
				wp_clear_scheduled_hook( 'rsvp_payment_reminder',array($rsvp_id) );
				wp_schedule_single_event($time,'rsvp_payment_reminder',array($rsvp_id));			
			}	
		}

		if($rsvprow)
			$profile = rsvp_row_to_profile($rsvprow);
	}
	else {
		$profile = rsvpmaker_profile_lookup( $e );
		if ( empty( $profile ) ) {
			$profile = rsvpmaker_session_profile_get();
		}
	}

	if ( $profile ) {

		$first = $profile['first'];

		$last = $profile['last'];

	}

	if ( isset( $_GET['rsvp'] ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) && rsvpmaker_can_modify_rsvp( intval( $_GET['rsvp'] ), $post->ID )) {

		$rsvp_confirm = rsvp_get_confirm( $post->ID );

		$rsvpconfirm = $rsvp_confirm;
	$rsvp_id = intval($_GET['rsvp']);
	$rsvpconfirm .= rsvpmaker_guestparty($rsvp_id,true);

	} elseif ( isset( $_COOKIE[ 'rsvp_for_' . $post->ID ] ) && ! $email_context && is_single() ) {

		$rsvp_confirm = rsvp_get_confirm( $post->ID );

		if ( $rsvprow ) {

			$permalink .= ( strpos( $permalink, '?' ) ) ? '&' : '?';

			$rsvpconfirm = '

<h4>' . $rsvp_options['update_rsvp'] . '?</h4>	

<p><a href="' . esc_url_raw( $permalink . 'update=' . $rsvp_id . '&e=' . $rsvprow['email'] . '&k=' . rsvpmaker_update_key( $rsvp_id, $post->ID ) ) .'&t='.time(). '#rsvpnow">' . esc_html__( 'Yes', 'rsvpmaker' ) . '</a>, ' . esc_html__( 'I want to update this record for ', 'rsvpmaker' ) .  esc_html( $rsvprow['first'] . ' ' . $rsvprow['last'] ) . '</p>
<p>Or <a href="' . esc_url_raw( $permalink . 'new='.$post->ID.'&t='.time()). '#rsvpnow">' . esc_html__( 'New Entry', 'rsvpmaker' ) . '</a></p>

';

		}
	}

	$nomatch = false;
	$copy_prefill = false;

	if ( ( ( $e && isset( $_GET['rsvp'] ) ) || ( is_user_logged_in() && ! $email_context ) ) ) {

		if ( $rsvprow && is_single() ) {
			$master_rsvp = $rsvprow['id'];

			$rsvpwithdraw = sprintf( '<div><input type="checkbox" checked="checked" name="withdraw[]" value="%d"> %s %s</div>', esc_attr( $rsvprow['id'] ),  esc_html( $rsvprow['first'] ),  esc_html( $rsvprow['last'] ) );

			$answer = ( $rsvprow['yesno'] ) ? esc_html__( 'Yes', 'rsvpmaker' ) : esc_html__( 'No', 'rsvpmaker' );

			$rsvpconfirm .= '<div class="rsvpdetails"><p>' . esc_html__( 'Your RSVP', 'rsvpmaker' ) . ": $answer</p>\n";

			$profile = $details = rsvp_row_to_profile( $rsvprow );
			$payment_details = rsvpmaker_get_payment_details_html( $post, $rsvprow, $profile );

			if ( ! isset( $_GET['rsvp'] ) ) {

				

				if ( $results = $wpdb->get_results( $wpdb->prepare('SELECT * FROM %i WHERE master_rsvp=%d', $wpdb->prefix . 'rsvpmaker', $rsvprow['id']), ARRAY_A ) ) {

					$rsvpconfirm .= '<p>' . esc_html__( 'Guests', 'rsvpmaker' ) . ':</p>';

					foreach ( $results as $row ) {

						$rsvpconfirm .=  esc_html( $row['first'] . ' ' . $row['last'] ) . '<br />';

						$rsvpwithdraw .= sprintf( '<div><input type="checkbox" checked="checked" name="withdraw[]" value="%d"> %s %s</div>', esc_attr( $row['id'] ),  esc_html( $row['first'] ),  esc_html( $row['last'] ) );

					}
				}
			}

			$rsvpconfirm .= "</p></div>\n";

		}
		else
			$nomatch = true;
	} elseif ( $e && isset( $_GET['update'] ) ) {

		$rsvprow = null;
		if ( rsvpmaker_can_modify_rsvp( intval( $_GET['update'] ), $post->ID ) ) {
			$sql = $wpdb->prepare( 'select * from %i WHERE event=%d AND LOWER(email)=LOWER(%s) AND id=%d', $wpdb->prefix . 'rsvpmaker',$post->ID, $e, intval($_GET['update']) );
			$rsvprow = $wpdb->get_row( $sql, ARRAY_A );
		}

		if ( $rsvprow ) {
			$master_rsvp = $rsvprow['id'];
			$answer = ( $rsvprow['yesno'] ) ? esc_html__( 'Yes', 'rsvpmaker' ) : esc_html__( 'No', 'rsvpmaker' );
			$guestprofile = $details = rsvp_row_to_profile( $rsvprow );
		}
		else
			$nomatch = true;
	} elseif ( $e && isset( $_GET['copy'] ) ) {

		$sql = $wpdb->prepare( 'select * from %i WHERE LOWER(email)=LOWER(%s) AND id=%d AND master_rsvp=0', $wpdb->prefix . 'rsvpmaker', $e, intval( $_GET['copy'] ) );

		$copyrow = $wpdb->get_row( $sql, ARRAY_A );
		// The copied RSVP belongs to a different event, so the key is checked against that row's own event.
		if ( $copyrow && ! rsvpmaker_can_modify_rsvp( (int) $copyrow['id'], (int) $copyrow['event'] ) ) {
			$copyrow = null;
		}

		if ( $copyrow ) {
			$copy_profile = rsvp_row_to_profile( $copyrow );
			if ( is_array( $copy_profile ) ) {
				$allowed_fields = rsvpmaker_allowed_profile_fields_for_event( $post->ID );
				$filtered_profile = array();

				foreach ( $copy_profile as $name => $value ) {
					$key = sanitize_key( $name );
					if ( empty( $key ) || ! isset( $allowed_fields[ $key ] ) || ! is_scalar( $value ) ) {
						continue;
					}
					$filtered_profile[ $key ] = sanitize_text_field( $value );
				}

				if ( ! empty( $copyrow['email'] ) ) {
					$filtered_profile['email'] = sanitize_email( $copyrow['email'] );
				}

				if ( ! empty( $copyrow['phone'] ) ) {
					$filtered_profile['phone'] = sanitize_text_field( $copyrow['phone'] );
				}

				if ( ! empty( $copyrow['phone_type'] ) ) {
					$filtered_profile['phone_type'] = sanitize_text_field( $copyrow['phone_type'] );
				}

				unset( $filtered_profile['id'], $filtered_profile['event'], $filtered_profile['master_rsvp'], $filtered_profile['guestof'], $filtered_profile['details'] );
				$profile = array_merge( is_array( $profile ) ? $profile : array(), $filtered_profile );
				unset( $profile['id'], $profile['event'], $profile['master_rsvp'], $profile['guestof'] );
				$rsvprow = null;
				$first = isset( $profile['first'] ) ? $profile['first'] : $first;
				$last = isset( $profile['last'] ) ? $profile['last'] : $last;
				$copy_prefill = true;
			}
		} else {
			$nomatch = true;
		}
	}

	if('rsvpmaker_template' == $post->post_type)
		$dateblock = rsvpmaker_format_event_dates( $post->ID, true ); //'<p><em>Template Preview</em></p>';
	else {
	$dateblock = ( strpos( $post->post_content, 'rsvpdateblock]' ) || strpos( $post->post_content, 'wp:rsvpmaker/rsvpdateblock' ) ) ? '' : rsvpmaker_format_event_dates( $post->ID );
	$event     = get_rsvpmaker_event( $post->ID );
	if ( $event ) {
		$dur       = isset($event->display_type) ? $event->display_type : '';
		$last_time = (int) $event->ts_end;
		$firstrow  = $event->date;
	} else {
		$dur = $last_time = $firstrow = '';
	}
	}

	if($nomatch && (!empty($_GET['rsvp']) || !empty($_GET['update']) || !empty($_GET['copy'])) ) {
		$rsvpconfirm = '<div style="border: thin solid #000; padding: 20px;font-size: large;">'.__('RSVP Record expired or not found.','rsvpmaker').' '.__('If you have already registered, enter your email address in the form below and we can send you a new secure link.','rsvpmaker').'</div>';
	}
	elseif ( ! empty( $rsvpconfirm ) || !empty($payment_details) ) {
		$rsvpconfirm = '<div id="rsvpconfirm"><h3>' .  esc_html( esc_html__( 'Registration Saved', 'rsvpmaker' ) ) . "</h3>\n" . $payment_details . $rsvpconfirm . '</div>';
	}
	// $content = '<div>'.$content;

	if ( ! $formonly && ! empty( $dateblock ) ) {
		$content = $dateblock . $content;
	}

	if ( ! empty( $rsvpconfirm ) ) {

		$content = $rsvpconfirm . $content;
	}

	if ( $copy_prefill ) {
		$content = '<div id="rsvpconfirm"><h3>' .  esc_html__( 'Registration Details Loaded', 'rsvpmaker' ) . '</h3><p>' .  esc_html__( 'We copied your previous RSVP details into this form. Please review and submit.', 'rsvpmaker' ) . '</p></div>' . $content;
	}

	if ( isset( $_GET['rsvp'] ) ) {

		// don't repeat form

		$link = get_permalink();
		//fix for patchstack report
		$args = array(
			'e'      => sanitize_text_field($_GET['e']),
			'update' => sanitize_text_field($_GET['rsvp']),
		);
		$forward_key = rsvpmaker_request_key( $post->ID );
		if ( $forward_key ) {
			$args['k'] = $forward_key;
		}

		$link = add_query_arg( $args, $link );

		$content .= sprintf( '<p><a href="%s#rsvpnow">%s</a>', esc_url_raw( $link ),  esc_html( $rsvp_options['update_rsvp'] ) );

		$confirmed_content[ $post->ID ] = $content;

		return $content;

	}

	$showbutton = apply_filters( 'rsvpmaker_showbutton', $showbutton );

	if ( isset( $rsvp_on ) && $rsvp_on ) {

		// check for responses so far



		$attendees = $wpdb->get_results( $wpdb->prepare('SELECT first,last,note FROM %i WHERE event=%d AND yesno=1 ORDER BY id DESC',$wpdb->prefix . 'rsvpmaker',$post->ID) );

		$total = sizeof( $attendees ); // (int) $wpdb->get_var($sql);

		if ( isset( $rsvp_max ) && $rsvp_max ) {

			$blanks_allowed = ( $total + 1 ) - $rsvp_max;

			if ( $total >= $rsvp_max ) {

				$too_many = true;
			}

			$blanks_allowed = $rsvp_max - ( $total );

			if ( ! isset( $answer ) ) {

				$blanks_allowed--;
			}
		} else {
			$blanks_allowed = 10000000;
		}

		if ( $rsvp_count ) {

			$content .= '<div class="signed_up_ajax" id="signed_up_' . esc_attr( $post->ID ) . '" post="' . esc_attr( $post->ID ) . '"></div>';

		}

		$now = time();

		$rsvplink = get_rsvp_link( $post->ID, true );
		if ( !is_rsvpmaker_deadline_future( $post->ID ) ) {
			$content .= '<p class="rsvp_status">' . esc_html__( 'RSVP deadline is past', 'rsvpmaker' ) . '</p>';
		} 
		elseif ( isset( $rsvpstart ) && ( $now < $rsvpstart ) ) {

			$content .= '<p class="rsvp_status">' .  esc_html( esc_html__( 'RSVPs accepted starting: ', 'rsvpmaker' ) . mb_convert_encoding( rsvpmaker_date( $rsvp_options['long_date'], $rsvpstart  ), 'UTF-8' ) ) . '</p>';

		} elseif ( isset( $too_many ) ) {

			$content .= '<p class="rsvp_status">' .  esc_html( esc_html__( 'RSVPs are closed', 'rsvpmaker' ) ) . '</p>';
			if ( isset( $rsvpwithdraw ) ) {

				$nonce_field = ( defined( 'RSVPMAKER_NONCE_ACTION' ) && defined( 'RSVPMAKER_NONCE_FIELD' ) ) 
					? wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false ) 
					: '';
				$form_html = sprintf( '<h3>%s</h3><form method="post" action="%s">%s<p><button>%s</button></p>%s</form>',  esc_html( esc_html__( 'To cancel, check the attendee names to be removed', 'rsvpmaker' ) ), esc_url_raw( $rsvplink ), $rsvpwithdraw, esc_html__( 'Cancel RSVP', 'rsvpmaker' ), $nonce_field );
				$content .= wp_kses( $form_html, dcarr_kses_form() );

			}
		}
		elseif ( ( $rsvp_on && is_admin() && isset( $_GET['page'] ) && ( $_GET['page'] != 'rsvp' ) ) || ( $rsvp_on && rsvpmaker_is_email_context() ) || ( $rsvp_on && isset( $_GET['load'] ) ) ) { // when loaded into editor
			if(!strpos($post->post_content,'rsvplink') && !strpos($post->post_content,'rsvpmaker/button'))//if button not already displayed
				$content .= sprintf( $rsvp_options['rsvplink'], $rsvplink );
		} elseif ( $rsvp_on && $login_required && ! is_user_logged_in() ) { // show button, coded to require login
			if(!strpos($post->post_content,'rsvplink') && !strpos($post->post_content,'rsvpmaker/button'))//if button not already displayed
				$content .= sprintf( $rsvp_options['rsvplink'], wp_login_url($rsvplink) );
		} elseif ( $rsvp_on && ! is_admin() && ! $formonly && ( ! is_single() || $showbutton ) ) { // show button
			if(!strpos($post->post_content,'rsvplink') && !strpos($post->post_content,'rsvpmaker/button'))//if button not already displayed
				$content .= sprintf( $rsvp_options['rsvplink'], $rsvplink );
		} elseif ( $rsvp_on && ( is_single() || is_admin() || $formonly ) ) {

			ob_start();
			echo '<div id="rsvpsection">';
			?>

<form id="rsvpform" action="<?php echo esc_url_raw( $permalink ); ?>" method="post">
<h3 id="rsvpnow"><?php echo  esc_html( $rsvp_options['rsvp_form_title'] ); ?></h3> 

			<?php

			if ( get_post_meta( $post->ID, '_rsvp_form_show_date', true ) ) {
				echo '<div class="date_on_form">' . wp_kses_post( rsvpmaker_format_event_dates( $post->ID ) ) . '</div>';
			}

			if ( $rsvp_instructions ) {
				echo '<p>' . wp_kses_post( nl2br( $rsvp_instructions ) ) . '</p>';
			}

			if ( ! empty( $profile['id'] ) ) {
				echo '<div class="rsvp_update_notice"><p><strong>' .  esc_html( esc_html__( 'You are updating an existing RSVP.', 'rsvpmaker' ) ) . '</strong></p><p>' .  esc_html( esc_html__( 'Your guest list and party size can be changed. For paid events, the total fee will be recalculated, previous payments will be credited, and any new balance due will be shown before payment.', 'rsvpmaker' ) ) . '</p></div>';
			}

			if ( $rsvp_show_attendees ) {

				  echo '<p class="rsvp_status">' .  esc_html( esc_html__( 'Names of attendees will be displayed publicly, along with the contents of the notes field.', 'rsvpmaker' ) ) . '</p>';

				if ( $rsvp_show_attendees == 2 ) {

					echo ' (' .  esc_html__( 'only for logged in users', 'rsvpmaker' ) . ')';
				}

				echo '</p>';

			}

			if ( $rsvp_yesno ) {
				echo '<p>' .  esc_html__( 'Your Answer', 'rsvpmaker' );
				?>
				: <input name="yesno" class="radio_buttons" type="radio" value="1" 
				<?php
				if ( ! isset( $rsvprow ) || $rsvprow['yesno'] ) {
					echo 'checked="checked"';
				}
				?>
/> <?php echo esc_html__( 'Yes', 'rsvpmaker' ); ?> <input name="yesno" type="radio"  class="radio_buttons" value="0" 
				<?php
				if ( isset( $rsvprow['yesno'] ) && ( $rsvprow['yesno'] == 0 ) ) {
					echo 'checked="checked"';
				}
				?>
/> 
				<?php
				echo  esc_html( esc_html__( 'No', 'rsvpmaker' ) ) . '</p>';
			} else {
				echo '<input name="yesno" type="hidden" value="1" />';
			}

			rsvphoney_ui();

			if ( !empty($dur) && ( $slotlength = ! empty( $custom_fields['_rsvp_timeslots'][0] ) ) ) {

				?>

<div><?php  esc_html_e( 'Number of Participants', 'rsvpmaker' ); ?>: <select name="participants">

<option value="1">1</option>

<option value="2">2</option>

<option value="3">3</option>

<option value="4">4</option>

<option value="5">5</option>

<option value="6">6</option>

<option value="7">7</option>

<option value="8">8</option>

<option value="9">9</option>

<option value="10">10</option>

</select></div>
<div><?php  esc_html_e( 'Choose timeslots', 'rsvpmaker' ); ?></div>

				<?php

				$t = rsvpmaker_strtotime( $firstrow['datetime'] );

				$dur = $firstrow['duration'];

				if ( strpos( $dur, ':' ) ) {

					$dur = rsvpmaker_strtotime( $dur );
				}

				$day = rsvpmaker_date( 'j', $t );

				$month = date( 'n', $t );

				$year = date( 'Y', $t );

				$hour = rsvpmaker_date( 'G', $t );

				$minutes = rsvpmaker_date( 'i', $t );

				$slotlength = explode( ':', $slotlength );

				$min_add = $slotlength[0] * 60;

				$min_add = ( empty( $slotlength[1] ) ) ? $min_add : ( $min_add + $slotlength[1] );

				for ( $i = 0; ( $slot = rsvpmaker_mktime( $hour, $minutes + ( $i * $min_add ), 0, $month, $day, $year ) ) < $dur; $i++ ) {

					$sql = 'SELECT SUM(participants) FROM ' . $wpdb->prefix . "rsvp_volunteer_time WHERE time=$slot AND event = $post->ID";

					$signups = ( $signups = $wpdb->get_var( $sql ) ) ? $signups : 0;

					echo '<div><input type="checkbox" name="timeslot[]" value="' . esc_attr( $slot ) . '" /> ' .  esc_html( rsvpmaker_date( ' ' . $rsvp_options['time_format'], $slot ) ) . " " .  esc_html( $signups ) . " " .  esc_html( esc_html__( 'participants signed up', 'rsvpmaker' ) ) . "</div>";

				}
			}

			$pricing = rsvp_get_pricing($post->ID);
			if ($pricing && ($pricing[0]->price != '0.00')) {

				$pf = '';

				$options = '';

				foreach ( $pricing as $index => $price_row ) {

					if ( empty($price_row->price ) ) { // no price = $0 where no other price is specified
						continue;
					}

					$price = (float) $price_row->price;

					$deadstring = '';

					if ( ! empty( $price_row->price_deadline ) ) {

						$deadline = (int) $price_row->price_deadline;

						if ( time() > $deadline ) {

							continue;

						} else {
							if(!empty($price_row->niceDeadline))
								$deadstring = ' (' . esc_html__( 'until', 'rsvpmaker' ) . ' ' .  esc_html( $price_row->niceDeadline ) . ')';
						}
					}

					$display[ $index ] = $price_row->unit . ' @ ' . ( ( $rsvp_options['paypal_currency'] == 'USD' ) ? '$' : $rsvp_options['paypal_currency'] ) . ' ' . number_format( $price, 2, $rsvp_options['currency_decimal'], $rsvp_options['currency_thousands'] ) . $deadstring;

				}

				if ( isset( $custom_fields['_rsvp_count_party'][0] ) && $custom_fields['_rsvp_count_party'][0] ) {

					$number_prices = sizeof( $display );

					if ( $number_prices ) {

						if ( $number_prices == 1 ) { // don't show options, just one choice

							foreach ( $display as $index => $value ) {
								printf( '<h3 id="guest_count_pricing"><input type="hidden" name="guest_count_price" value="%s">%s</h3>', esc_attr( $index ),  esc_html( $value ) );
							}
						} else {

							foreach ( $display as $index => $value ) {

								$s = ( isset( $profile['pricechoice'] ) && ( $index == $profile['pricechoice'] ) ) ? ' selected="selected" ' : '';

								$options .= sprintf( '<option value="%d" %s>%s</option>', $index, $s,  esc_html( $value ) );

							}

							printf( '<div id="guest_count_pricing"><label>' .  esc_html( esc_html__( 'Pricing Options', 'rsvpmaker' ) ) . ':</label> <select name="guest_count_price"  id="guest_count_price">%s</select></div>', wp_kses($options, dcarr_kses_form()) );

						}
					}
				} else {

					if ( sizeof( $display ) ) {

						foreach ( $display as $index => $value ) {

							if ( empty( $pricing ) ) {

								continue;
							}

							if(!empty($pricing[$index])) {
								$price = (float) $pricing[ $index ]->price;
								$unit = $pricing[ $index ]->unit;
								$pf .= '<div class="paying_for_tickets"><select name="payingfor[' . esc_attr( $index ) . ']" class="tickets"><option value="0">0</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option><option value="6">6</option><option value="7">7</option><option value="8">8</option><option value="9">9</option><option value="10">10</option></select><input type="hidden" name="unit[' . esc_attr( $index ) . ']" value="' . esc_attr( $unit ) . '" />' .  esc_html( $value ) . '<input type="hidden" name="price[' . esc_attr( $index ) . ']" value="' . esc_attr( $price ) . '" /></div>' . "\n";
							} 

						}
					}

					if ( ! empty( $pf ) ) {

						echo '<h3>' .  esc_html( esc_html__( 'Paying For', 'rsvpmaker' ) ) . '</h3><p>' . wp_kses( $pf, dcarr_kses_form() ) . "</p>\n";
					}
				}

			}

			rsvpmaker_basic_form( $form );
				// coupon code

			if ( ! empty( $custom_fields['_rsvp_coupon_code'][0] ) ) {
				$code = (empty($profile['coupon_code'])) ? '' : esc_attr($profile['coupon_code']);
				echo '<p id="coupon_field"><label>' .  esc_html( esc_html__( 'Coupon Code:', 'rsvpmaker' ) ) . '</label> <input type="text" name="coupon_code" size="10" value="' . esc_attr( $code ) . '" /></p><p id="coupon_field_prompt"><a href="#coupon_field" id="coupon_field_add">' .  esc_html( esc_html__('Add coupon code','rsvpmaker') ) . '</a></p>';
			}
			global $rsvp_required_field;
			$rsvp_required_field['email'] = 'email';// at a minimum			

			rsvpmaker_recaptcha_output();
			if ( isset( $rsvp_options['privacy_confirmation'] ) && ( $rsvp_options['privacy_confirmation'] == '1' ) ) {

				echo '<p><input type="checkbox" name="profile[privacy_consent]" id="privacy_consent" value="1" required /> ' . wp_kses_post( $rsvp_options['privacy_confirmation_message'] ) . '</p>';

				if ( ! in_array( 'privacy_consent', $rsvp_required_field ) ) {

					$rsvp_required_field[] = 'privacy_consent';
				}
			}

			if ( isset( $rsvp_required_field ) ) {

				echo '<div id="jqerror"></div><input type="hidden" name="required" id="required" value="' . esc_attr( implode( ',', $rsvp_required_field ) ) . '" />';
			}

			?>

	<p> 

	  <input type="submit" id="rsvpsubmit" style="<?php echo esc_attr(get_rsvp_submit_button_css()); ?>" name="Submit" value="<?php  esc_html_e( 'Submit', 'rsvpmaker' ); ?>" /> 

	</p> 

<input type="hidden" name="rsvp_id" id="rsvp_id" value="
			<?php
			if ( isset( $profile['id'] ) ) {
				echo esc_attr( $profile['id'] );}
			?>
" /><?php
			// Carry the signed key with the form so the update POST is authorized (the page was loaded with a valid key).
			if ( ! empty( $profile['id'] ) && (int) $profile['id'] && rsvpmaker_can_modify_rsvp( (int) $profile['id'], $post->ID ) ) {
				printf( '<input type="hidden" name="rsvp_key" id="rsvp_key" value="%s" />', esc_attr( rsvpmaker_update_key( (int) $profile['id'], $post->ID ) ) );
			}
			?><input type="hidden" name="event" id="event" value="<?php echo esc_attr( $post->ID ); ?>" /><?php if ( defined( 'RSVPMAKER_NONCE_ACTION' ) && defined( 'RSVPMAKER_NONCE_FIELD' ) ) { wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); } ?>

</form>	

</div>

			<?php
			$content .= ob_get_clean();
		}

		if ( isset( $_GET['err'] ) ) {

			$error = sanitize_text_field($_GET['err']);

			$content = '<div id="rsvpconfirm" >

<h3 class="rsvperror">' . esc_html__( 'Error', 'rsvpmaker' ) . '<br />' . esc_attr( $error ) . '</h3>

<p>' . esc_html__( 'Please correct your submission.', 'rsvpmaker' ) . '</p>

</div>

' . $content;

		}

		if ( ( ( $rsvp_show_attendees == 1 ) || ( ( $rsvp_show_attendees == 2 ) && is_user_logged_in() ) ) && $total && ! isset( $_GET['load'] ) && ! isset( $_POST['profile'] ) ) {

			// use api

			$content .= '<p><button class="rsvpmaker_show_attendees" post_id="' . esc_attr( $post->ID ) . '" >' . esc_html__( 'Show Attendees', 'rsvpmaker' ) . '</button></p>';
			$content .= '<div id="attendees-' . esc_attr( $post->ID ) . '"></div>';

		}
	} // end if($rsvp_on)

	$terms = get_the_term_list( $post->ID, 'rsvpmaker-type', '', ', ', ' ' );

	if ( $terms && is_string( $terms ) ) {

		$content .= '<p class="rsvpmeta">' . esc_html__( 'Event Types', 'rsvpmaker' ) . ': ' . $terms . '</p>';
	}

	$content = apply_filters( 'rsvpmaker_event_content_bottom', $content, $custom_fields );

	return $content;

}


// Moved from rsvpmaker-util.php during cleanup
function rsvpmaker_date_title( $title, $sep = '&raquo;', $seplocation = 'left' ) {

		global $post;

		global $wpdb;

		if ( empty( $post->post_type ) ) {
			return $title;
		}

		if(empty($title))
			$title = $post->post_title;

		if ( $post->post_type == 'rsvpmaker' ) {

			// get first date associated with event

			$event = get_rsvpmaker_event($post->ID);

			$title .= rsvpmaker_date( 'F jS', rsvpmaker_strtotime( $event->ts_start ) );

			if ( $seplocation == 'right' ) {

				$title .= " $sep ";

			} else {
				$title = " $sep $title ";
			}
		}

		return $title;

}

