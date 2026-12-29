<?php
/**
 * Email Subscription Management
 * Handles user profile integration and subscription preferences
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Add hooks for user profile
add_action( 'show_user_profile', 'rsvpmaker_email_subscription_profile_section' );
add_action( 'edit_user_profile', 'rsvpmaker_email_subscription_profile_section' );
add_action( 'personal_options_update', 'rsvpmaker_email_subscription_profile_save' );
add_action( 'edit_user_profile_update', 'rsvpmaker_email_subscription_profile_save' );

// Add admin menu page
add_action( 'admin_menu', 'rsvpmaker_email_subscription_admin_menu' );

/**
 * Display email subscription section in user profile
 */
function rsvpmaker_email_subscription_profile_section( $user ) {
	if ( ! current_user_can( 'edit_user', $user->ID ) ) {
		return;
	}

	$user_email = $user->user_email;
	$message_types = rsvpmail_get_standard_message_types();
	$unsubscribed_types = rsvpmail_get_type_unsubscribes( $user_email );
	$is_fully_unsubscribed = rsvpmail_is_problem( $user_email ) ? true : false;

	?>
	<h2><?php esc_html_e( 'Email Subscription Preferences', 'rsvpmaker' ); ?></h2>
	<table class="form-table" role="presentation">
		<tbody>
			<tr>
				<th><label><?php esc_html_e( 'Email', 'rsvpmaker' ); ?></label></th>
				<td>
					<strong><?php echo esc_html( $user_email ); ?></strong>
					<?php if ( $is_fully_unsubscribed ) { ?>
						<p style="color: red;"><strong><?php esc_html_e( 'Currently unsubscribed from all emails', 'rsvpmaker' ); ?></strong></p>
					<?php } ?>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Message Type Subscriptions', 'rsvpmaker' ); ?></label></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><span><?php esc_html_e( 'Message Type Subscriptions', 'rsvpmaker' ); ?></span></legend>
						<?php if ( ! empty( $message_types ) ) { ?>
							<form method="post" id="rsvpmaker-email-subscriptions">
								<?php wp_nonce_field( 'rsvpmaker_email_subscriptions', 'rsvpmaker_email_nonce' ); ?>
								<?php foreach ( $message_types as $type_key => $type_label ) { ?>
									<div style="margin: 10px 0;">
										<label>
											<input type="checkbox" 
												name="rsvpmaker_email_subscriptions[]" 
												value="<?php echo esc_attr( $type_key ); ?>"
												<?php echo in_array( $type_key, $unsubscribed_types ) ? '' : 'checked'; ?>>
											<span><?php echo esc_html( $type_label ); ?></span>
										</label>
									</div>
								<?php } ?>
								<p class="description"><?php esc_html_e( 'Uncheck a message type to stop receiving that type of email.', 'rsvpmaker' ); ?></p>
							</form>
						<?php } else { ?>
							<p><?php esc_html_e( 'No message type subscriptions available.', 'rsvpmaker' ); ?></p>
						<?php } ?>
					</fieldset>
				</td>
			</tr>
		</tbody>
	</table>
	<?php
}

/**
 * Save email subscription preferences from user profile
 */
function rsvpmaker_email_subscription_profile_save( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		return;
	}

	// Check nonce
	if ( ! isset( $_POST['rsvpmaker_email_nonce'] ) || 
		 ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rsvpmaker_email_nonce'] ) ), 'rsvpmaker_email_subscriptions' ) ) {
		return;
	}

	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) {
		return;
	}

	$user_email = $user->user_email;
	$message_types = array_keys( rsvpmail_get_standard_message_types() );
	
	// Get currently subscribed types from form
	$subscribed = isset( $_POST['rsvpmaker_email_subscriptions'] ) ?
		array_map( 'sanitize_text_field', wp_unslash( $_POST['rsvpmaker_email_subscriptions'] ) ) :
		array();

	// Find types to unsubscribe from and to re-subscribe to
	foreach ( $message_types as $type ) {
		if ( in_array( $type, $subscribed ) ) {
			// User wants to receive this type - remove unsubscribe if it exists
			rsvpmail_remove_type_unsubscribe( $user_email, $type );
		} else {
			// User wants to unsubscribe from this type - add unsubscribe if doesn't exist
			if ( ! rsvpmail_is_type_unsubscribed( $user_email, $type ) ) {
				rsvpmail_add_type_unsubscribe( $user_email, $type );
			}
		}
	}
}

/**
 * Add admin menu page for email subscription management
 */
function rsvpmaker_email_subscription_admin_menu() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	add_submenu_page(
		'tools.php',
		__( 'Email Subscriptions', 'rsvpmaker' ),
		__( 'Email Subscriptions', 'rsvpmaker' ),
		'manage_options',
		'rsvpmaker-email-subscriptions',
		'rsvpmaker_email_subscription_admin_page'
	);
}

/**
 * Render email subscription admin page
 */
function rsvpmaker_email_subscription_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'rsvpmaker' ) );
	}

	$message_types = rsvpmail_get_standard_message_types();

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Email Subscription Management', 'rsvpmaker' ); ?></h1>
		
		<div id="rsvpmaker-email-subscription-tabs" class="nav-tab-wrapper">
			<a href="#by-type" class="nav-tab nav-tab-active" data-tab="by-type">
				<?php esc_html_e( 'View by Message Type', 'rsvpmaker' ); ?>
			</a>
			<a href="#by-email" class="nav-tab" data-tab="by-email">
				<?php esc_html_e( 'Search by Email', 'rsvpmaker' ); ?>
			</a>
		</div>

		<div id="by-type" class="rsvpmaker-tab-content" style="display: block;">
			<?php rsvpmaker_email_subscription_by_type(); ?>
		</div>

		<div id="by-email" class="rsvpmaker-tab-content" style="display: none;">
			<?php rsvpmaker_email_subscription_by_email(); ?>
		</div>
	</div>

	<script>
	document.querySelectorAll('.nav-tab').forEach(tab => {
		tab.addEventListener('click', function(e) {
			e.preventDefault();
			const targetTab = this.dataset.tab;
			
			// Hide all tabs
			document.querySelectorAll('.rsvpmaker-tab-content').forEach(content => {
				content.style.display = 'none';
			});
			
			// Remove active class
			document.querySelectorAll('.nav-tab').forEach(t => {
				t.classList.remove('nav-tab-active');
			});
			
			// Show target tab
			document.getElementById(targetTab).style.display = 'block';
			this.classList.add('nav-tab-active');
		});
	});
	</script>
	<?php
}

/**
 * Display subscriptions by message type
 */
function rsvpmaker_email_subscription_by_type() {
	global $wpdb;

	$message_types = rsvpmail_get_standard_message_types();
	$table = $wpdb->base_prefix . 'rsvpmailer_blocked';

	?>
	<h2><?php esc_html_e( 'Unsubscribe Status by Message Type', 'rsvpmaker' ); ?></h2>
	
	<?php foreach ( $message_types as $type_key => $type_label ) { ?>
		<div style="margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px;">
			<h3><?php echo esc_html( $type_label ); ?></h3>
			<?php
				$sql = $wpdb->prepare(
					"SELECT email, timestamp FROM %i WHERE message_type = %s AND code = 'unsubscribed' ORDER BY timestamp DESC LIMIT 50",
					$table,
					$type_key
				);
				$results = $wpdb->get_results( $sql );

				if ( ! empty( $results ) ) {
					?>
					<p><?php echo sprintf( esc_html_e( '%d email(s) unsubscribed', 'rsvpmaker' ), count( $results ) ); ?></p>
					<table class="widefat striped" style="max-height: 400px; overflow-y: auto;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Email', 'rsvpmaker' ); ?></th>
								<th><?php esc_html_e( 'Unsubscribed', 'rsvpmaker' ); ?></th>
								<th><?php esc_html_e( 'Action', 'rsvpmaker' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $results as $row ) { ?>
								<tr>
									<td><?php echo esc_html( $row->email ); ?></td>
									<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->timestamp ) ) ); ?></td>
									<td>
										<button class="button button-small" onclick="rsvpmakerResubscribe('<?php echo esc_attr( $row->email ); ?>', '<?php echo esc_attr( $type_key ); ?>')">
											<?php esc_html_e( 'Re-subscribe', 'rsvpmaker' ); ?>
										</button>
									</td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
					<?php
				} else {
					echo '<p>' . esc_html__( 'No unsubscribes for this message type.', 'rsvpmaker' ) . '</p>';
				}
			?>
		</div>
	<?php } ?>
	<?php
}

/**
 * Display subscriptions by email address
 */
function rsvpmaker_email_subscription_by_email() {
	global $wpdb;

	$message_types = rsvpmail_get_standard_message_types();
	$table = $wpdb->base_prefix . 'rsvpmailer_blocked';

	if ( ! isset( $_GET['rsvpmaker_email_search'] ) ) {
		?>
		<h2><?php esc_html_e( 'Search Email Address', 'rsvpmaker' ); ?></h2>
		<form method="get">
			<?php wp_nonce_field( 'rsvpmaker_email_search', 'rsvpmaker_search_nonce' ); ?>
			<input type="hidden" name="page" value="rsvpmaker-email-subscriptions">
			<p>
				<input type="email" name="rsvpmaker_email_search" placeholder="<?php esc_attr_e( 'Enter email address', 'rsvpmaker' ); ?>" required>
				<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Search', 'rsvpmaker' ); ?>">
			</p>
		</form>
		<?php
		return;
	}

	// Verify nonce
	if ( ! isset( $_GET['rsvpmaker_search_nonce'] ) || 
		 ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['rsvpmaker_search_nonce'] ) ), 'rsvpmaker_email_search' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'rsvpmaker' ) );
	}

	$search_email = sanitize_email( wp_unslash( $_GET['rsvpmaker_email_search'] ) );

	if ( empty( $search_email ) || ! is_email( $search_email ) ) {
		echo '<p style="color: red;">' . esc_html__( 'Please enter a valid email address.', 'rsvpmaker' ) . '</p>';
		return;
	}

	$search_email = strtolower( $search_email );

	// Get all unsubscribes for this email
	$sql = $wpdb->prepare(
		"SELECT message_type, code, timestamp FROM %i WHERE email = %s ORDER BY message_type",
		$table,
		$search_email
	);
	$results = $wpdb->get_results( $sql );

	?>
	<h2><?php echo sprintf( esc_html__( 'Subscription Status for %s', 'rsvpmaker' ), esc_html( $search_email ) ); ?></h2>
	
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Message Type', 'rsvpmaker' ); ?></th>
				<th><?php esc_html_e( 'Status', 'rsvpmaker' ); ?></th>
				<th><?php esc_html_e( 'Date', 'rsvpmaker' ); ?></th>
				<th><?php esc_html_e( 'Action', 'rsvpmaker' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
				$result_map = array();
				foreach ( $results as $row ) {
					if ( ! empty( $row->message_type ) ) {
						$result_map[ $row->message_type ] = $row;
					}
				}

				// Check for all-encompassing unsubscribe
				$all_unsubscribed = false;
				foreach ( $results as $row ) {
					if ( empty( $row->message_type ) && $row->code === 'unsubscribed' ) {
						$all_unsubscribed = true;
						break;
					}
				}

				if ( $all_unsubscribed ) {
					?>
					<tr style="background-color: #ffcccc;">
						<td colspan="2">
							<strong><?php esc_html_e( 'Unsubscribed from ALL messages', 'rsvpmaker' ); ?></strong>
						</td>
						<td><?php 
							foreach ( $results as $row ) {
								if ( empty( $row->message_type ) ) {
									echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->timestamp ) ) );
									break;
								}
							}
						?></td>
						<td>
							<button class="button button-small" onclick="rsvpmakerResubscribe('<?php echo esc_attr( $search_email ); ?>', 'all')">
								<?php esc_html_e( 'Reactivate All', 'rsvpmaker' ); ?>
							</button>
						</td>
					</tr>
					<?php
				}

				foreach ( $message_types as $type_key => $type_label ) {
					if ( isset( $result_map[ $type_key ] ) ) {
						$row = $result_map[ $type_key ];
						?>
						<tr style="background-color: #ffe6e6;">
							<td><?php echo esc_html( $type_label ); ?></td>
							<td><?php esc_html_e( 'Unsubscribed', 'rsvpmaker' ); ?></td>
							<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->timestamp ) ) ); ?></td>
							<td>
								<button class="button button-small" onclick="rsvpmakerResubscribe('<?php echo esc_attr( $search_email ); ?>', '<?php echo esc_attr( $type_key ); ?>')">
									<?php esc_html_e( 'Re-subscribe', 'rsvpmaker' ); ?>
								</button>
							</td>
						</tr>
						<?php
					} else {
						?>
						<tr>
							<td><?php echo esc_html( $type_label ); ?></td>
							<td><?php esc_html_e( 'Subscribed', 'rsvpmaker' ); ?></td>
							<td>-</td>
							<td>
								<button class="button button-small" onclick="rsvpmakerUnsubscribe('<?php echo esc_attr( $search_email ); ?>', '<?php echo esc_attr( $type_key ); ?>')">
									<?php esc_html_e( 'Unsubscribe', 'rsvpmaker' ); ?>
								</button>
							</td>
						</tr>
						<?php
					}
				}
			?>
		</tbody>
	</table>

	<p style="margin-top: 20px;">
		<a href="<?php echo esc_url( add_query_arg( array( 'rsvpmaker_email_search' => '' ), admin_url( 'tools.php?page=rsvpmaker-email-subscriptions' ) ) ); ?>" class="button">
			<?php esc_html_e( 'Search Another Email', 'rsvpmaker' ); ?>
		</a>
	</p>

	<script>
	function rsvpmakerResubscribe(email, messageType) {
		const action = messageType === 'all' ? 'Remove from blocklist' : 'Re-subscribe from ' + messageType;
		if (confirm('<?php esc_html_e( 'Confirm:', 'rsvpmaker' ); ?> ' + action + ' for ' + email + '?')) {
			// TODO: Add AJAX call to handle resubscribe
			alert('Feature coming soon - manual database editing required for now');
		}
	}

	function rsvpmakerUnsubscribe(email, messageType) {
		if (confirm('<?php esc_html_e( 'Unsubscribe', 'rsvpmaker' ); ?> ' + email + ' from ' + messageType + '?')) {
			// TODO: Add AJAX call to handle unsubscribe
			alert('Feature coming soon - manual database editing required for now');
		}
	}
	</script>
	<?php
}
