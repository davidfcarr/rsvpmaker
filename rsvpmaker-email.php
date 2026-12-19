<?php
use RSVPbyDrewM\MailChimp\MailChimp as MailChimpRSVP;

$rsvpmaker_message_type = '';

// Message type constants for type-specific unsubscribes
if (!defined('RSVP_MESSAGE_TYPE_NOTIFICATION')) {
	define('RSVP_MESSAGE_TYPE_NOTIFICATION', 'rsvp_notification');
	define('RSVP_MESSAGE_TYPE_CONFIRMATION', 'rsvp_confirmation');
	define('RSVP_MESSAGE_TYPE_NEWSLETTER', 'newsletter');
	define('RSVP_MESSAGE_TYPE_ROLE_REMINDER', 'role_reminder');
	define('RSVP_MESSAGE_TYPE_AGENDA', 'agenda_email');
	define('RSVP_MESSAGE_TYPE_ROLE_SIGNUPS', 'role_signups_summary');
}

function rsvpemail_tag($post_id = 0, $blog_id = 0) {
	global $post;
	if(empty($post_id) && !empty($post->ID))
		$post_id = $post->ID;
	if(empty($blog_id))
		$blog_id = get_current_blog_id();
	return 'rsvpemail-'.$blog_id.'-'.$post_id;
}

function rsvpmailer($mail, $bypass = []) {
	if(defined('RSVPMAILOFF'))
	{
		$log = sprintf('<p style="color:red">RSVPMaker Email Disabled</p><pre>%s</pre>',  esc_html( var_export( $mail, true ) ) );
		// error_log('RSVPMaker Email Disabled '.var_export($mail,true));
		return;
	}
	$description = is_array($bypass) ? '' : $bypass; //legacy
	if(empty($bypass) || !is_array($bypass))
		$bypass = rsvpmail_bypass();
	// error_log('22 rsvpmailer sending to '.$mail["to"].' subject: '.$mail["subject"]);
	global $post, $rsvp_options, $rsvpmaker_message_type;
	if(empty($mail['Tag']))
		$mail['Tag'] = rsvpemail_tag();
	if(strpos($mail['to'],'@example.com'))
		return; // don't try to send to fake addresses
	$mail = apply_filters('rsvpmailer_mail',$mail);
	if(strpos($mail['to'],','))
		$mail['to'] = explode(',',$mail['to']); //break multiple addresses into an array
	if(is_array($mail['to'])) {
		$single = $mail;
		foreach($mail['to'] as $to) {
			$single['to'] = trim($to);
			$errors = rsvpmailer($single,$description);
		}
		return;
	}
	
	// Set message_type from mail array or global variable
	$message_type = !empty($mail['message_type']) ? $mail['message_type'] : $rsvpmaker_message_type;
	
	if(empty($mail['skip_check']))
		$problem = rsvpmail_is_problem($mail['to'], $message_type);
	else
		$problem = false;
	if($problem) {
		$mail['html'] = '[content omitted]';
		return $mail['to'].' not sent - '.$problem;
	}
	if(isset($mail['message_type'])) {
		$rsvpmailer_rule = apply_filters('rsvpmailer_rule','permit',$mail['to'], $mail['message_type']);
		if($rsvpmailer_rule == 'deny') {
			$mail['html'] = '[content omitted]';
			$message = $mail['to'].' blocks messages of the type: '.$rsvpmaker_message_type;
			rsvpemail_error_log($message,$mail);
			return $message;
		}
	}

	$mail['html'] = rsvpmaker_personalize_email($mail['html'],$mail['to'],$description);
	if(isset($mail['text']))
		$mail['text'] = rsvpmaker_personalize_email($mail['text'],$mail['to'],$description);

	if(isset($mail['subject']))
		{
			//$mail['subject'] = str_replace('&#039;',"'",html_entity_decode(do_shortcode($mail['subject'])));
			$mail['subject'] = wp_specialchars_decode(do_shortcode($mail['subject']),ENT_QUOTES);
		}
	if(isset($mail['html']))
	{
		$mail['html'] = do_shortcode($mail['html']);
	}

	if(empty($rsvp_options["from_always"]) && !empty($rsvp_options["smtp_useremail"]))
		$rsvp_options["from_always"] = $rsvp_options["smtp_useremail"];

	$site_url = get_site_url();
	$p = explode('//',$site_url);
	$via = $p[1];
	if(empty($mail['fromname']))
		$mail['fromname'] = get_bloginfo('name');

	if(!strpos($mail['fromname'],'(via'))
		$mail['fromname'] = $mail['fromname'] . ' (via '.$via.')';

	$rsvp_options = apply_filters('rsvp_email_options',$rsvp_options);
	if(empty($mail['html']))
	$mail['html'] = wpautop($mail['text']);
	if(empty($mail['text']))
	$mail['text'] = strip_tags($mail['html']);

	$unsubscribe_email = (strpos($mail['to'],'noreply')) ? '' : $mail['to'];

	// Build unsubscribe URL with message_type parameter if available
	$unsub_url = site_url('?rsvpmail_unsubscribe='.$unsubscribe_email);
	if(!empty($message_type)) {
		$unsub_url .= '&message_type='.urlencode($message_type);
	}

	if(!strpos($mail['text'],'rsvpmail_unsubscribe'))
		$mail['text'] .= "\n\nUnsubscribe from email notifications\n".$unsub_url;

	if(!strpos($mail['html'],'/html>'))
		$mail['html'] = "<html><body>\n".$mail['html']."\n</body></html>";		
	if(!strpos($mail['html'],'rsvpmail_unsubscribe'))
		$mail['html'] = str_replace('</html>',"\n<p>".sprintf('Unsubscribe from email notifications<br /><a href="%s">%s</a></p>',esc_url($unsub_url),esc_url($unsub_url)).'</html>',$mail['html']);

	$postmark = get_rsvpmaker_postmark_options();
	if(in_array($mail['to'],$bypass)) {
		// error_log('bypass '.var_export($mail,true));
	}
	elseif(rsvpmaker_postmark_is_active()) {
		// error_log('101 rsvpmailer sending via postmark '.var_export($mail,true));
		return rsvpmaker_postmark_send($mail);
	}
	// error_log('rsvpmailer sending via wp_mail '.var_export($mail,true));
	if(function_exists('rsvpmailer_override'))
		return rsvpmailer_override($mail);
	if(empty($mail['from'])) {
		$rto = $rsvp_options['rsvp_to'];
		if(strpos($rto,','))
		{
			$parts = explode(',',$rto);
			$rto = trim($parts[0]);
		}
		$mail['from'] = $rto;
	}
	if(!empty($rsvp_options['from_always']) && ($rsvp_options['from_always'] != $mail['from']))
	{
		if(empty($mail['replyto']))
			$mail['replyto'] = $mail['from'];
		$mail['from'] = $rsvp_options['from_always'];
	}

	if(!isset($rsvp_options["smtp"]) || empty($rsvp_options["smtp"]) || ('other' == $rsvp_options["smtp"]))
		{
		$to = $mail["to"];
		$subject = $mail["subject"];
		if(!empty($mail["html"]))
			{
			$mail["html"] = str_replace('*|UNSUB|*',$unsub_url,$mail["html"]);

				$body = $mail["html"];

				if(function_exists('set_html_content_type') ) // if using sendgrid plugin
					add_filter('wp_mail_content_type', 'set_html_content_type');
				else
					$headers[] = 'Content-Type: text/html; charset=UTF-8';
			}
		else {
			$body = $mail["text"];			
		}
		$headers[] = 'From: '.$mail["fromname"]. ' <'.$mail["from"].'>'."\r\n";
		if(!empty($mail["replyto"]))
			$headers[] = 'Reply-To: '.$mail["replyto"] ."\r\n";
		if(!empty($mail['attachments'])) {
			$attachments = $mail['attachments'];
			printf( '<p>Attachments: %s</p>', wp_kses_post( var_export($attachments,true) ) );
		}
		else
			$attachments = [];
		if(isset($mail["ical"]))
			{
			$temp = tmpfile();
			fwrite($temp, $mail["ical"]);
			$metaDatas = stream_get_meta_data($temp);
			$tmpFilename = $metaDatas['uri'];
			$icalname = $tmpFilename .'.ics';
			rename($tmpFilename,$icalname);
			$attachments[] = $icalname;
			}

		wp_mail( $to, $subject, $body, $headers, $attachments );
		if(function_exists('set_html_content_type') )
			remove_filter('wp_mail_content_type', 'set_html_content_type');
		return;
	}
	require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
	require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
	require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
	$rsvpmail = new PHPMailer\PHPMailer\PHPMailer();	

	if(!empty($rsvp_options["smtp"]))
	{
		$rsvpmail->IsSMTP(); // telling the class to use SMTP

	if($rsvp_options["smtp"] == "gmail") {
		$rsvpmail->SMTPAuth   = true;                  // enable SMTP authentication
		$rsvpmail->SMTPSecure = "tls";                 // sets the prefix to the servier
		$rsvpmail->Host       = "smtp.gmail.com";      // sets GMAIL as the SMTP server
		$rsvpmail->Port       = 587;                   // set the SMTP port for the GMAIL server
	}
	elseif($rsvp_options["smtp"] == "sendgrid") {
	$rsvpmail->SMTPAuth   = true;                  // enable SMTP authentication
	$rsvpmail->Host = 'smtp.sendgrid.net';
	$rsvpmail->Port = 587; 
	}
	elseif(!empty($rsvp_options["smtp"]) ) {
	$rsvpmail->Host = $rsvp_options["smtp_server"]; // SMTP server
	$rsvpmail->SMTPAuth=true;
	if(isset($rsvp_options["smtp_prefix"]) && $rsvp_options["smtp_prefix"] )
		$rsvpmail->SMTPSecure = $rsvp_options["smtp_prefix"];                 // sets the prefix to the server
	$rsvpmail->Port=$rsvp_options["smtp_port"];
	}
	$rsvpmail->Username= (!empty($rsvp_options["smtp_username"]) ) ? $rsvp_options["smtp_username"] : '';
	$rsvpmail->Password= (!empty($rsvp_options["smtp_password"]) ) ? $rsvp_options["smtp_password"] : '';		
	}

 $rsvpmail->CharSet = 'UTF-8';
 if(!empty($mail['toname']))
	$name = $mail['toname'];
else
	$name = rsvpmaker_email_to_name($mail["to"]);
 if(empty($name))
	 $rsvpmail->AddAddress($mail["to"]);
else
	$rsvpmail->AddAddress($mail["to"],$name);

 if(isset($mail["cc"]) )
	 $rsvpmail->AddCC($mail["cc"]);
if(isset($_GET['debug']))
{
	if(isset($mail['attachments']))
		echo '<p>Attachments set</p>';
	else
		echo '<p>Attachments NOT set</p>';
}
if(isset($mail['attachments']) && is_array($mail['attachments']))
	foreach($mail['attachments'] as $path) {
		$rsvpmail->AddAttachment($path);
		if(isset($_GET['debug']))
		printf('<p>Trying to add %s</p>',  esc_html( $path ) );
	}
$site_url = get_site_url();
$p = explode('//',$site_url);
$via = "(via ". $p[1].')';
if(is_admin() && isset($_GET['debug']))
	$rsvpmail->SMTPDebug = 4;
if(!empty($rsvp_options["smtp_useremail"]))
 	{
	 $rsvpmail->SetFrom($rsvp_options["smtp_useremail"], $mail["fromname"]. $via);
	 $rsvpmail->AddReplyTo($mail["from"], $mail["fromname"]);
	}
 else
	 $rsvpmail->SetFrom($mail["from"], $mail["fromname"]. $via); 
 $rsvpmail->ClearReplyTos();
 $rsvpmail->AddReplyTo($mail["from"], $mail["fromname"]);
if(!empty($mail["replyto"]))
 $rsvpmail->AddReplyTo($mail["replyto"]);

if(!empty($mail["bcc"]) && is_array($mail["bcc"]))
{
	 foreach($mail["bcc"] as $bcc)
		 $rsvpmail->AddBCC($bcc);
}

$rsvpmail->Subject = $mail["subject"];
if($mail["html"])
	{
	$rsvpmail->isHTML(true);
	$rsvpmail->Body = $mail["html"];	
	if(isset($mail["text"]) && !strpos($mail["text"],'</')) // make sure there's no html in our text part
		$rsvpmail->AltBody = $mail["text"];
	else
	{
		$striphead = preg_replace('/<html.+\/head>/si','',$mail["html"]);
		$rsvpmail->AltBody = trim(strip_tags($striphead) );		
		$rsvpmail->WordWrap = 150;
	}
	}
	else
		{
			$rsvpmail->Body = $mail["text"];
			$rsvpmail->WordWrap = 150;
		}

	if(isset($mail["ical"]))
		$rsvpmail->Ical = $mail["ical"];
	$errors = '';
	try {
		$rsvpmail->Send();
	} catch (phpmailerException $e) {
		echo  esc_html($e->errorMessage());
		$errors .= $e->errorMessage();
	} catch (Exception $e) {
		echo  esc_html($e->getMessage()); //Boring error messages from anything else!
		$errors .= $e->getMessage();
	}
	$errors .= $rsvpmail->ErrorInfo;
	rsvpemail_error_log($errors,$mail);
	if(empty($errors) && isset($mail['post_id']))
		add_post_meta($mail['post_id'],'rsvpmail_sent',$mail['to']);
	return $errors;
}

function rsvpemail_error_log($errors,$mail = array()) {
	if(empty($errors))
		return;
	$mail['html'] = $mail['text'] = '';
	$errors .= ' '.date('r').' '.var_export($mail,true);
	if(!empty($mail['post_id']))
		add_post_meta($mail['post_id'],'rsvpmail_error_log',$errors);
}

  // Avoid name collisions.
  if (!class_exists('RSVPMaker_Email_Options'))
      : class RSVPMaker_Email_Options
      {
          // this variable will hold url to the plugin  
          var $plugin_url;

          // name for our options in the DB
          var $db_option = 'chimp';

          // Initialize the plugin
          function __construct()
          {
              $this->plugin_url = trailingslashit( WP_PLUGIN_URL.'/'. dirname( plugin_basename(__FILE__) ) );

          }

          // handle plugin options
          function get_options()
          {
              $email = get_option('admin_email');
			  // default values
              $options = array(
			  'chimp-key' => ''
			  ,'chimp-list' => ''
			  ,'chimp_add_new_users' => false
			  ,"add_notify" => $email
			  );

              // get saved options
              $saved = get_option($this->db_option);

              // assign them
              if (is_array($saved)) {
                  foreach ($saved as $key => $option)
                      $options[$key] = $option;
              }

              // update the options if necessary
              if ($saved != $options)
                  update_option($this->db_option, $options);

              //return the options  
              return $options;
          }

          // Set up everything
          function install()
          {
              // set default options
              $this->get_options();
          }

          // handle the options page
          function handle_options()
          {
			if(isset($_POST["add_cap"])  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
			{
				foreach($_POST["add_cap"] as $role => $type)
					{
						$role = sanitize_text_field($role);
						if($type == 'publish')
							add_rsvpemail_caps_role($role, true);
						else
							add_rsvpemail_caps_role($role);								
					}
			}

		if(isset($_POST["remove_cap"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
			{
				foreach($_POST["remove_cap"] as $role => $type)
					{
						remove_rsvpemail_caps_role(sanitize_text_field($role));								
					}
			}

			if(isset($_POST['rsvpmailer_list_confirmation_message']) || isset($_POST['rsvpmail_list_rsvpmodal_css']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION )) {
				update_option('rsvpmailer_list_confirmation_message',wp_kses_post(stripslashes($_POST['rsvpmailer_list_confirmation_message'])));
				update_option('rsvpmail_list_rsvpmodal_on',isset($_POST['rsvpmail_list_rsvpmodal_on']));
				update_option('rsvpmail_list_rsvpmodal_css',array_map('sanitize_text_field',$_POST['rsvpmail_list_rsvpmodal_css']));
				update_option('rsvpmail_list_rsvpmodal_content',array_map('sanitize_text_field',$_POST['rsvpmail_list_rsvpmodal_content']));
			}
			if(!empty($_POST['rsvpelist'])) {
				if(!wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
					die('data error');
			}

              $options = $this->get_options();

              if (isset($_POST["emailsubmitted"]) || isset($_POST["mailing_address"])) {
				  //$options = array();
				  if(is_array($options))
                  foreach ($options as $name => $value)
				  	{
					if(isset($_POST[$name]))
					$options[$name] = sanitize_text_field($_POST[$name]);
				  	}
				  if(empty($_POST['chimp_add_new_users']))
					 $options['chimp_add_new_users'] = false;
                  update_option($this->db_option, $options);

                  echo '<div class="updated fade"><p>'. esc_html__( 'Plugin settings saved - mailing list.','rsvpmaker').'</p></div>';
              }

              // URL for form submit, equals our current page
              $action_url = admin_url('options-general.php?page=rsvpmaker_settings');
?>
<script>
tinymce.init({
selector:"textarea.mce",plugins: "link",
block_formats: 'Paragraph=p',
menu: {
format: { title: 'Format', items: 'bold italic | removeformat' },
style_formats: [
{ title: 'Inline', items: [
	{ title: 'Bold', format: 'bold' },
	{ title: 'Italic', format: 'italic' },
]},]},
toolbar: 'bold italic link',
relative_urls: false,
remove_script_host : false,
});	
</script>
<div class="wrap" style="max-width:950px !important;">
<?php rsvpmaker_admin_heading( esc_html__( 'RSVPMaker Email List','rsvpmaker'),__FUNCTION__,'email_list'); ?>
<p>RSVPMaker provides its own mailing list management for sending event invitations and email newsletters. Because you shouldn't rely on the email server bundled with your website hosting for large-volume sending of email, the mailing list features are most useful in combination with the <a href="<?php echo esc_url( admin_url('options-general.php?page=rsvpmaker_settings&tab=postmark') ); ?>">Postmark integration</a>.</p><p>Postmark is a good all-in-one solution for both broadcast / mailing list messages and reliable delivery of transactional messages such as RSVP confirmations.</p>
<h3>Postmark Integration</h3>
<?php
if(!is_multisite() || current_user_can('manage_network') )
	rsvpmaker_postmark_options();
else {
	if(rsvpmaker_postmark_is_live())
		echo '<p>Postmark integration is active on this website, ensuring reliable email delivery.</p>';	
	echo '<p>Postmark settings are controlled by the network administrator on WordPress multisite installations.</p>';
}
?>
<!--  RSVPMaker also integrates with <a href="#mailchimp">Mailchimp</a>, provides limited support for <a href="#mailpoet">MailPoet</a>, and allows you to set <a href="#smtpetc">SMTP Mail Server options</a>. -->
<form method="post" action="<?php echo esc_url( admin_url('options-general.php?page=rsvpmaker_settings') ); ?>">
<?php
rsvpemail_from_settings();
?>
<h3>Built-in Mailing List</h3>
<p>To manage the built-in list, see <a href="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list') ); ?>">RSVPMailer Mailing List</a></p>
<p>An RSVPMaker Email List Signup block is available for embedding a signup block in a page of your site. It can also be included as a sidebar or footer widget.</p>
<p><image src="<?php echo esc_url( plugins_url('rsvpmaker/images/email-list-signup.png') ); ?>" width="600" height="445">
<p>You also have the option of displaying the a popup version of the signup form to website visitors not recognized as list subscribers. <a href="<?php echo esc_url( site_url('?show_rsvp_popup=1') ); ?>" target="_blank">See preview</a> (will display after 5 seconds).</p>
<?php
$rsvpmail_list_rsvpmodal_on = get_option('rsvpmail_list_rsvpmodal_on');
$rsvpmail_list_rsvpmodal_css = get_rsvpmail_list_rsvpmodal_css();
$options = get_rsvpmail_list_rsvpmodal_content();
$title = $options['title'];
$footer_text = $options['footer_text'];
$rsvpmail_list_rsvpmodal_on_val = $rsvpmail_list_rsvpmodal_on ? 1 : 0;
$theme_style = rsvpmail_filter_style_json();
$theme_colors = empty($theme_style['colors']) ? array() : $theme_style['colors'];
$theme_gradients = empty($theme_style['gradients']) ? array() : $theme_style['gradients'];
printf('<p><input type="checkbox" name="rsvpmail_list_rsvpmodal_on" value="1" %s> Popup On <span="show_popup_options_checkbox"><input type="checkbox" onclick="showPopupOptions()"> Show Popup Options</span></p>', checked( $rsvpmail_list_rsvpmodal_on_val, 1, false ) );
echo '<div id="show_popup_options" style="display:none;">';
printf('<p>Title<br><input type="text" name="rsvpmail_list_rsvpmodal_content[title]" value="%s" ></p>', esc_attr( $title ) );
printf('<p>Footer Text<br><input type="text" name="rsvpmail_list_rsvpmodal_content[footer_text]" value="%s" ></p>', esc_attr( $footer_text ) );
printf('<p>Width <input type="text" name="rsvpmail_list_rsvpmodal_css[width]" value="%s" > Distance from Top <input type="text" name="rsvpmail_list_rsvpmodal_css[top]" value="%s" > </p>', esc_attr( array_shift( $rsvpmail_list_rsvpmodal_css ) ), esc_attr( array_shift( $rsvpmail_list_rsvpmodal_css ) ) );
foreach($rsvpmail_list_rsvpmodal_css as $label => $content) {
	printf('<p>CSS for %s<br><textarea rows="4" cols="80" name="rsvpmail_list_rsvpmodal_css[%s]">%s</textarea></p>',  esc_html( $label ), esc_attr( $label ),  esc_html( $content ) );
}
echo '<p>Examples of an additional CSS customization: .rsvpmodal-header h3 {font-size: 20px;} .rsvpmodal-body p {font-size: 18px;} .rsvpmodal-footer p {font-size: 12px;} </p>';
echo '<h2 id="theme_colors">Colors used in your theme</h2>';
foreach($theme_colors as $index => $color) {
	printf('<div style="display: inline-block; width: 200px;">%s<br>%s<br><div style="width: 200px; height: 15px; border: thin solid #000; background-color:%s"></div></div>',  esc_html( $index ),  esc_html( $color ), esc_attr( $color ) );
}
echo '<h2 id="theme_gradients">Gradients used in your theme</h2>';
foreach($theme_gradients as $index => $color) {
	printf('<div style="display: inline-block; width: 200px;">%s<br>%s<br><div style="width: 200px; height: 15px; border: thin solid #000; background-gradient:%s"></div></div>',  esc_html( $index ),  esc_html( $color ), esc_attr( $color ) );
}
//echo '</div>';
?>
<h3>Add to Mailing List Checkbox for RSVP Forms</h3>
<p>You can include an "Add me to your email list" checkbox on your RSVP forms to enlist people when they sign up for your events. This works with both MailChimp and MailPoet.</p>
<p><image src="<?php echo esc_url( plugins_url('rsvpmaker/images/mailing_list_checkbox.png') ); ?>" width="600" height="198">
<br /><em>Adding the Mailing List Checkbox block (left) and Checkbox as it appears on the form (right)</em></p>
</div>
<?php rsvpmaker_add_to_list_on_rsvp_form(); ?>

<h3>Subscription Confirmation Message</h3>
<p>If you would like to set a message to be displayed whenever someone confirms their subscription to the RSVPMaker's own email list, you can set that here. The placeholder code *|EMAIL|* maybe used to display the subscriber's email address.</p>
<p><textarea name="rsvpmailer_list_confirmation_message" class="mce"><?php echo wp_kses_post( get_option('rsvpmailer_list_confirmation_message') );?></textarea></p>
<input type="hidden" name="tab" value="email">
<?php 
wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
submit_button();
$form = rsvpmail_signup_form();
printf('<p>This snippet of code can be embedded in any external site from which you accept email list signups.</p><pre>%s</pre>',  esc_html( $form ) );
?>
</form>
<p>See also: <a target="_blank" href="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template') ); ?>">Email Template</a></p>

<?php              
          }
      }

  else
      : exit("Class already declared!");
  endif;

  // create new instance of the class
  $RSVPMaker_Email_Options = new RSVPMaker_Email_Options();
  global $RSVPMaker_Email_Options;
  if (isset($RSVPMaker_Email_Options)) {
      // register the activation function by passing the reference to our instance
      register_activation_hook(__FILE__, array(&$RSVPMaker_Email_Options, 'install'));
  }

function RSVPMaker_Chimp_Add($email, $merge_vars, $status = 'pending') {
$chimp_options = get_option('chimp');
if(empty($chimp_options) || empty($chimp_options["chimp-key"]))
	return;

$apikey = $chimp_options["chimp-key"];
$listId = $chimp_options["chimp-list"]; 

try {
	$MailChimp = new MailChimpRSVP($apikey);
} catch (Exception $e) {
		wp_mail($chimp_options["add_notify"],"RSVPMaker_Chimp_Add error for $email ",$e->getMessage() .' email'.$email.' '.var_export($merge_vars,true));
    return;
}

$MailChimp = new MailChimpRSVP($apikey);

$result = $MailChimp->post("lists/$listId/members", array(
                'email_address' => $email,
                'merge_fields'        => $merge_vars,
				'status' => $status));

	if(!empty($chimp_options["add_notify"]))
	{
		 if($MailChimp->success() ) {
			wp_mail($chimp_options["add_notify"],"RSVPMaker_Chimp_Add invite sent to $email ",var_export($merge_vars, true));
		}
		else  {
			// factor out already on list?
			wp_mail($chimp_options["add_notify"],"RSVPMaker_Chimp_Add error for $email ",$MailChimp->getLastError());
		return $MailChimp->getLastError();
		}
	}
}

function RSVPMaker_register_chimpmail($user_id) {
$chimp_options = get_option('chimp', array());
//attempt to add people who register with website, if specified on user form
if(empty($chimp_options["chimp_add_new_users"]))
	return;
$new_user = get_userdata($user_id);
$email = $new_user->user_email;
$merge_vars["FNAME"] = $new_user->first_name;
$merge_vars["LNAME"] = $new_user->last_name;
RSVPMaker_Chimp_Add($email, $merge_vars);
}

function rsvpmaker_next_scheduled( $post_id, $returnint = false ) {
	global $rsvp_options;
	global $rsvpnext_time;
	if($returnint && !empty($rsvpnext_time[$post_id]))
		return $rsvpnext_time[$post_id];
	//
    $crons = _get_cron_array();
    if ( empty($crons) )
        return false;
	$msg = '';
    foreach ( $crons as $timestamp => $cron ) {
		foreach($cron as $hook => $properties)
			{
			if(strpos($hook,'svpmaker_cron_email'))
				foreach($properties as $key => $property_array)
					{
					if(in_array($post_id,$property_array["args"]))
						{
						$schedule = (empty($property_array["schedule"])) ? '' : $property_array["schedule"];
						$rsvpnext_time[$post_id] = $timestamp;
						if($returnint)
							return $timestamp;
						$query = array('cancel' => implode('-',$property_array["args"]),RSVPMAKER_NONCE_FIELD => wp_create_nonce( RSVPMAKER_NONCE_ACTION ));
						$cancel = add_query_arg($query,get_permalink());
						$query = array('cronemailpreview' => implode('-',$property_array["args"]),RSVPMAKER_NONCE_FIELD => wp_create_nonce( RSVPMAKER_NONCE_ACTION ));
						$preview = add_query_arg($query,get_permalink());
						$note = admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_scheduled_email_list&editor_note='.$post_id);
						return mb_convert_encoding(rsvpmaker_date($rsvp_options["long_date"].' '.$rsvp_options["time_format"],$timestamp),'UTF-8').' '.$schedule . '<br><a href="'.$preview.'">Send Preview</a> | <a href="'.$cancel.'">Cancel</a>';
						}
					}
			}
    }
    return false;
}

function rsvpmaker_scheduled_email_list(  ) {
global $wpdb;
global $rsvp_options;
global $post;
if( empty( get_category_by_slug( 'rsvpmail-editors-note' ) ) )
	wp_create_category( 'RSVPMail Editors Note' );
?>
<div class="wrap">
<?php rsvpmaker_admin_heading( esc_html__( 'Scheduled Email List','rsvpmaker'),__FUNCTION__); ?>
<p><?php  esc_html_e('Use this screen to create or edit a schedule for sending your email at a specific date and time or on a recurring schedule.','rsvpmaker'); ?></p>
<?php
	if(isset($_REQUEST['post_id']))
	{
		$post_id = (int) $_REQUEST['post_id'];
		$permalink = get_permalink($post_id);
		$post = get_post($post_id);
		echo wp_kses( rsvpmaker_email_send_ui('', ''), dcarr_kses_form() );
		echo '<p><a href="'.esc_url($permalink).'">View Controls with Content</a></p>';
		//printf('<iframe width="%s" height="1000" src="%s"></iframe>','100%',add_query_arg('scheduling',1,$permalink));
	}
	elseif(isset($_GET['editor_note'])) {
		rsvpmail_editors_note_ui(intval($_GET['editor_note']));
	}
	else {
?>
<form method="get" action="edit.php"><input type="hidden" name="post_type" value="rsvpemail" /><input type="hidden" name="page" value="rsvpmaker_scheduled_email_list" /><h3><?php  esc_html_e('Choose a RSVP Mailer Post','rsvpmaker'); ?></h3>
	<select name="post_id"><?php
$sql = "SELECT ID, post_title FROM $wpdb->posts WHERE post_type='rsvpemail' AND (post_status='publish' OR post_status='draft') ORDER BY ID DESC ";
$results = $wpdb->get_results($sql);
if(is_array($results))
foreach($results as $row)
{
	printf('<option value="%d">%s</option>',esc_attr($row->ID), esc_html($row->post_title));
}
		  ?></select>
<button>Get</button>
</form>
<?php
	}

	if(isset($_GET['cancel'])) {
		$args[] = intval($_GET['cancel']);
		$args[] = intval($_GET['user_id']);
		$timestamp = intval($_GET['timestamp']);
		wp_unschedule_event($timestamp,'rsvpmailer_delayed_send',$args);
	}

    $crons = _get_cron_array();
    if ( empty($crons) )
         esc_html_e('None','rsvpmaker');
	else
	{
	printf('<h3>%s</h3>', esc_html__( 'Scheduled','rsvpmaker'));
	printf('<table  class="wp-list-table widefat fixed posts" cellspacing="0"><thead><tr><th>%s</th><th>%s</th></tr></thead><tbody>', esc_html__( 'Title','rsvpmaker'), esc_html__( 'Schedule','rsvpmaker'));
    foreach ( $crons as $timestamp => $cron ) {
		foreach($cron as $hook => $properties)
			{
			if($hook == 'rsvpmaker_cron_email') {
				foreach($properties as $key => $property_array)
					{
					////print_r($property_array);
					$post_id = array_shift($property_array["args"]);
					$post = get_post($post_id);
					if(!empty($post))
						{
					printf('<tr><td>%s <br /><a href="%s">%s</a> | <a href="%s">%s</a></td><td>',  esc_html( $post->post_title ), esc_url( admin_url( 'post.php?post=' . $post_id . '&action=edit' ) ),  esc_html__( 'Edit Post', 'rsvpmaker' ), esc_url( admin_url( 'edit.php?post_type=rsvpemail&page=rsvpmaker_scheduled_email_list&post_id=' . $post_id ) ),  esc_html__( 'Schedule Options', 'rsvpmaker' ) );
						$schedule = (empty($property_array["schedule"])) ? '' : $property_array["schedule"];

						echo  esc_html(mb_convert_encoding(rsvpmaker_date($rsvp_options["long_date"].' '.$rsvp_options["time_format"],$timestamp),'UTF-8')).' '. esc_html($schedule);
						echo '</td></tr>';
						}
					}
				}
				if($hook == 'rsvpmailer_delayed_send') {
					//wp_schedule_single_event( $t, 'rsvpmailer_delayed_send', array($post->ID, $current_user->ID));
					foreach($properties as $key => $property_array)
						{
						////print_r($property_array);
						$post_id = $property_array["args"][0];
						$posthash = $property_array["args"][2];
						$postvars = get_post_meta($post_id,'scheduled_send_vars'.$posthash,true);

						$signatures = get_post_meta($post_id,'signatures');
						$cancel_links = '';
						foreach($signatures as $signature) {
							$cancel = add_query_arg('cancel',implode('-',$signature),get_permalink($post_id)).'&' . RSVPMAKER_NONCE_FIELD . '='.wp_create_nonce( RSVPMAKER_NONCE_ACTION );
							$next = wp_next_scheduled('rsvpmailer_delayed_send',$signature);
							if($next) {
								$cancel_links .= sprintf('<p>%s | <a href="%s">cancel</a></p>',rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$next),$cancel);
								if(isset($_GET['showvars']))
									$cancel_links .= sprintf('<p>vars: %s</p>',var_export($postvars,true));
							}
							$next = wp_next_scheduled('rsvpmaker_cron_email',$signature);
							if($next) {
								$recurrence = wp_get_schedule( 'rsvpmaker_cron_email',$signature );
								$cancel_links .= sprintf('<p>%s %s | <a href="%s">cancel</a></p>',rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$next),$recurrence,$cancel);
								if(isset($_GET['showvars']))
									$cancel_links .= sprintf('<p>vars: %s</p>',var_export($postvars,true));
							}	
						}		

						$user_id = $property_array["args"][1];
						$post = get_post($post_id);
						if(!empty($post))
							{
							printf( '<tr><td>%s (%s)<br /><a href="%s">%s</a></td><td>%s</td></tr>',  esc_html( $post->post_title ),  esc_html__( 'Delayed Send', 'rsvpmaker' ), esc_url( admin_url( 'post.php?post=' . $post_id . '&action=edit' ) ),  esc_html__( 'Edit Post', 'rsvpmaker' ), wp_kses_post( $cancel_links ) );
							}
						}
					}
			}
    } // end cron loop
	echo '</table>';
	}
	rsvpmailer_post_promo_summary();
?>
<h3><?php  esc_html_e('Shortcodes for Scheduled Email Newsletters','rsvpmaker');?></h3>
<p><?php  esc_html_e('Shortcodes you can include with scheduled email include [rsvpmaker_upcoming] (which should be used without the calendar grid) and these others, intended specifically for newsletter style messages. The attributes are optional and shown with the default values.','rsvpmaker');?></p>
<p>[rsvpmaker_recent_blog_posts weeks=&quot;1&quot;] (<?php  esc_html_e('shows blog posts published within the timeframe, default 1 week','rsvpmaker');?>)</p>
<p>[rsvpmaker_looking_ahead days=&quot;30&quot; limit=&quot;10&quot;] (<?php  esc_html_e('include after rsvpmaker_upcoming for a linked listing of just the headlines and dates of events farther out on the schedule','rsvpmaker');?>)</p>
<?php
}

function rsvpmailer_post_promo_summary() {
	global $wpdb, $rsvp_options;
	if(isset($_GET['cancel_promo']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
	{
		delete_post_meta(intval($_GET['cancel_promo']),'pending_post_promo');
		echo '<p>Post promo cancelled</p>';
	}
	$promo_scheduled = wp_next_scheduled( 'rsvpmailer_post_promo' );
	if($promo_scheduled) {
	$results = $wpdb->get_results("select * from $wpdb->postmeta WHERE meta_key='pending_post_promo' ");
	$titles = '';
	foreach($results as $row) {
		$cancel = array(RSVPMAKER_NONCE_FIELD => wp_create_nonce( RSVPMAKER_NONCE_ACTION ),'cancel_promo'=>$row->post_id);
		$cancel_url = add_query_arg($cancel,admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_scheduled_email_list'));
		if($titles)
			$titles .= ', ';
		$titles .= '<strong>'.get_the_title($row->post_id).'</strong> (<a href="'.get_permalink($row->post_id).'">Send Now</a> | <a href="'.$cancel_url.'">Cancel</a>)';
	}
	printf('<p>Promo of latest blog post scheduled to send at %s, %d waiting %s</p>', esc_html(rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$promo_scheduled)),absint(sizeof($results)),wp_kses_post($titles));
	$checkstamp = $promo_scheduled + (5 * MINUTE_IN_SECONDS);
	$timestamp = wp_next_scheduled( 'rsvpmail_latest_post_promo_check' );
	if($timestamp != $checkstamp) {
		wp_unschedule_event( $timestamp, 'rsvpmail_latest_post_promo_check' );
		wp_schedule_event( $checkstamp, 'daily', 'rsvpmail_latest_post_promo_check' );	
	}

	}

	if(isset($_GET['cancel_batch']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
	{
		$post_id = intval($_GET['cancel_batch']);
		delete_post_meta($post_id,'rsvprelay_to_batch');
		echo '<p>Batch cancelled</p>';
	}
	else {
		$sql = "SELECT * FROM $wpdb->postmeta WHERE meta_key='rsvprelay_to_batch'";
		$results = $wpdb->get_results($sql);
		if(is_array($results) && !empty($results)) {
			echo '<h3>Pending Post Promo</h3>';
			echo '<p>Pending post promo for the following posts:</p>';
			echo '<table class="wp-list-table widefat fixed posts" cellspacing="0"><thead><tr><th>'. esc_html__( 'Post Title','rsvpmaker').'</th><th>'. esc_html__( 'Scheduled','rsvpmaker').'</th></tr></thead><tbody>';
			foreach($results as $row) {
				$post = get_post($row->post_id);
				if(!empty($post)) {
					//delete_post_meta($post->ID,'rsvprelay_to_batch');
					printf('<tr><td>%s</td><td>%s</td></tr>', esc_html($post->post_title),absint(sizeof(unserialize($row->meta_value))));
				}
			}
			echo '</tbody></table>';
			printf('<p><a href="%s">%s</a></p>',esc_url(add_query_arg(array('cancel_batch' => $results[0]->post_id,RSVPMAKER_NONCE_FIELD => wp_create_nonce( RSVPMAKER_NONCE_ACTION )),admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_scheduled_email_list'))), esc_html__( 'Cancel Batch Sending','rsvpmaker') );
			if ( ! wp_next_scheduled( 'rsvpmaker_postmark_chunked_batches' ) && rsvpmaker_postmark_is_active() ) {
				wp_schedule_event( strtotime('+95 seconds'), 'minute', 'rsvpmaker_postmark_chunked_batches' );
				printf('<p>%s</p>', esc_html__( 'Restarting scheduled chunked batch processing.', 'rsvpmaker' ));
			}
		}
	}
}

function rsvpmaker_cron_schedule_options() {
global $post, $wpdb, $rsvp_options;
$event_timestamp = rsvpmaker_strtotime('tomorrow 12:00');
$args = array($post->ID);
$cron = get_post_meta($post->ID,'rsvpmaker_cron_email',true);
if(!$cron)
	$cron = array('cronday' => rsvpmaker_date('w',$event_timestamp), 'cronhour' => rsvpmaker_date('G',$event_timestamp) );
$notekey = get_rsvp_notekey();

$ts = rsvpmaker_next_scheduled($post->ID);
if(empty($ts))
	{
	//echo '<p>Next broadcast: NOT SET</p>';
	$timestamp = rsvpmaker_strtotime('+1 hour');
	$day = (empty($cron["cron_active"]) || empty($cron["cronday"])) ? (int) date('w',$timestamp) : $cron["cronday"];
	$hour = (empty($cron["cron_active"]) || empty($cron["cronhour"])) ? (int) date('G',$timestamp)  : $cron["cronhour"];
	}
else
	{
	//printf('<p>Next broadcast: %s</p>',$ts);
	$ts = rsvpmaker_next_scheduled($post->ID, true);//get the integer value
	$day = date('w',$ts);
	$hour = date('G',$ts);
	}
?>
<p><input type="hidden" name="cron_active" value="1" <?php if(!empty($cron["cron_active"]) && ($cron['cron_active']) == '1') echo 'checked="checked"' ?> /> <?php echo  esc_html__( 'Create schedule relative to this day/time','rsvpmaker');?>: <select name="cronday">
<?php
$days = array( esc_html__( 'Sunday','rsvpmaker'), esc_html__( 'Monday','rsvpmaker'), esc_html__( 'Tuesday','rsvpmaker'), esc_html__( 'Wednesday','rsvpmaker'), esc_html__( 'Thursday','rsvpmaker'), esc_html__( 'Friday','rsvpmaker'), esc_html__( 'Saturday','rsvpmaker'));
foreach($days as $index => $daytext)
	{
	$selected = ($index == $day) ? ' selected="selected" ' : '';
	printf('<option  value="%s" %s>%s</option>', esc_attr( $index ), esc_attr( $selected ),  esc_html( $daytext ) );
	}
?>
</select>
 <select name="cronhour"> 
<?php
for($i=0; $i < 24; $i++)
	{
	$selected = ($i == $hour) ? ' selected="selected" ' : '';
	$padded = ($i < 10) ? '0'.$i : $i;
	if($i == 0)
		$twelvehour = "12 a.m.";
	elseif($i == 12)
		$twelvehour = "12 p.m.";
	elseif($i > 12)
		$twelvehour = ($i - 12) ." p.m.";
	else		
		$twelvehour = $i." a.m.";

	printf('<option  value="%s" %s>%s / %s</option>', esc_attr( $padded ), esc_attr( $selected ),  esc_html( $twelvehour ),  esc_html( $padded ) );
	}
?>
</select>
<?php  esc_html_e('Recurrence','rsvpmaker');?> <select name="cronrecur"><option value=""><?php echo  esc_html__( 'None','rsvpmaker');?></option>
<?php
$sked_meta = (empty($cron["cronrecur"])) ? ''  : $cron["cronrecur"];
$schedules = array('weekly','daily');
foreach ($schedules as $sked)
	{
	$selected = ($sked == $sked_meta) ? ' selected="selected" ' : '';
	printf('<option  value="%s" %s>%s</option>',esc_attr($sked),esc_attr( $selected ), esc_html($sked));
	}
?>
</select>
</p>

<?php
return;
if($event_timestamp)
{
	$evopt = '';
	$i = 1;
	$limit = 24 * 5;
	$days = 0;
	$dtext = '';
	while($i <= $limit)
	{
		if($i < 13)
			$i++;
		elseif($i == 13)
			{
				$i = 24;
				$days = 1;
				$dtext = ' (1 day before)';
			}
		else
			{
				$i += 24;
				$days++;
				$dtext = ' ('.$days .' days before)';
			}
		$deduct = $i * 60 * 60;
		$reminder = $event_timestamp - $deduct;
		$s = ($reminder == $ts) ? ' selected="selected" ' : '';

		$evopt .= '<option value="'.esc_attr($reminder).'"'.$s.'>'.rsvpmaker_date($rsvp_options['short_date'].' '.$rsvp_options['time_format'],$reminder).$dtext.'</option>';
	}
	$checked = (!empty($cron["cron_active"]) && ($cron["cron_active"]) == "relative") ? 'checked="checked"' : '';
printf('<p><input type="radio" name="cron_active" value="relative" %s /> Set reminder relative to event %s<br /><select name="cron_relative">%s</select></p>',esc_attr( $checked ), esc_html(rsvpmaker_date($rsvp_options['short_date'].' '.$rsvp_options['time_format'],$event_timestamp)),wp_kses($evopt, dcarr_kses_form()));
}
$checked = (!empty($cron["cron_active"]) && ($cron["cron_active"]) == "rsvpmaker_strtotime") ? 'checked="checked"' : '';
$timestring = ($ts) ? rsvpmaker_date('Y-m-d H:i:s',$ts) : rsvpmaker_date('Y-m-d H:00:00',rsvpmaker_strtotime('+ 1 hour'));
?>
<p><input type="radio" name="cron_active" value="rsvpmaker_strtotime" <?php echo esc_attr($checked); ?> /> Custom date time string <input type="text" name="cron_rsvpmaker_strtotime" value="<?php echo esc_attr($timestring); ?>" /></p>
<p><input type="radio" name="cron_active" value="clear" /> Clear schedule</p>

<p>
<?php
$preview = (!empty($cron["cron_preview"]) ) ? (int) $cron["cron_preview"] : 0;
$preview_options = '';
for($i = 0; $i < 25; $i++)
	{
	$s = ($i == $preview) ? ' selected="selected"' : '';
	$label = ($i) ? $i.' hours before' : 'none';
	$preview_options .= sprintf('<option value="%d" %s>%s</option>', esc_attr( $i ), $s,  esc_html( $label ) );
	}
?>
<?php  esc_html_e('Preview','rsvpmaker');?> <select name="cron_preview"><?php echo wp_kses($preview_options, dcarr_kses_form()); ?></select>
</p>

<p>
<?php
$condition = (!empty($cron["cron_condition"]) ) ? $cron["cron_condition"] : 'none';
$blog_options = $condition_options = '';
$conditions = array('none' =>  esc_html__( 'none','rsvpmaker'),'events' =>  esc_html__( 'Future events','rsvpmaker'),'posts' =>  esc_html__( 'Recent posts','rsvpmaker'),'and' =>  esc_html__( 'Both events and posts','rsvpmaker'),'or' =>  esc_html__( 'Either events or posts','rsvpmaker'));
foreach($conditions as $slug => $text)
	{
	$s = ($slug == $condition) ? ' selected="selected"' : '';
	$condition_options .= sprintf('<option value="%s" %s>%s</option>', esc_attr( $slug ), $s,  esc_html( $text ) );
	}
?>
<?php  esc_html_e('Test for','rsvpmaker');?>: <select name="cron_condition"><?php echo wp_kses($condition_options, dcarr_kses_form()); ?></select>
<br /><em><?php  esc_html_e('Broadcast will not be sent if it does not meet this test.','rsvpmaker');?></em>
</p>
<?php
}


function RSVPMaker_email_notice () {
global $post;
?>
	<div><h3>Email Editor</h3><p>Use the WordPress editor to compose the body of your message, with the post title as your subject line. <a href="<?php echo esc_url(get_permalink($post->ID)); ?>">View Post</a> will display your content in an email template, with a user interface for addressing options.</p>
<p>See also <a href="<?php echo esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_scheduled_email_list&post_id=')).esc_attr($post->ID); ?>">Scheduled email options</a></p>
</div><?php
}

add_action('admin_init','save_rsvpemail_data');

//legacy
function save_rsvpemail_data() {

if(empty($_POST) || empty($_REQUEST['post_id']) || empty($_REQUEST['page']) || ($_REQUEST['page'] != 'rsvpmaker_scheduled_email_list'))
	return;
if( ! wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	return;
$post_id = (int) $_REQUEST['post_id'];

if(isset($_POST['scheduled_email'])  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
{
	if(is_array($_POST['scheduled_email']))
		$scheduled_email = array_map('sanitize_text_field',$_POST['scheduled_email']);
	else
		$scheduled_email = sanitize_text_field($_POST['scheduled_email']);
	update_post_meta($post_id,'scheduled_email',$scheduled_email);
}

if(!empty($_POST["email"]["from_name"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	{
	global $wpdb, $current_user, $post;
	$post_id = $post->ID;		
		$ev = array_map('sanitize_text_field',$_POST["email"]);
		if(empty($ev["headline"]))
			$ev["headline"] = 0;
		foreach($ev as $name => $value)
			{
			$value = sanitize_text_field($value);
			$field = '_email_'.$name;
			$single = true;
			$current = get_post_meta($post_id, $field, $single);

			if($value && ($current == "") )
				add_post_meta($post_id, $field, $value, true);

			elseif($value != $current)
				update_post_meta($post_id, $field, $value);

			elseif($value == "")
				delete_post_meta($post_id, $field, $current);
			}
	}
	if( (isset($_POST["cron_active"]) || !empty($_POST["cron_relative"])) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
	$chosen = (int) $_POST["chosen"]; 
	if(empty($_POST['cronday']))
	{
		$cronday = (int) $_POST['cronday'];
		$days = array('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday');
		$day = $days[$cronday];
	}
	if(!empty($_POST['notesubject']) || !empty($_POST['notebody']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	{
		global $current_user;
		$newpost['post_title'] = sanitize_text_field(stripslashes($_POST['notesubject']));
		$newpost['post_content'] = wp_kses_post(rsvpautog(stripslashes($_POST['notebody'])));
		$newpost['post_type'] = 'post';
		$newpost['post_status'] = sanitize_text_field($_POST['status']);
		$newpost['post_author'] = $current_user->ID;
		$chosen = wp_insert_post( $newpost );
	}

	if(!empty($_POST['notekey']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )	
	{
		if(!empty($_POST['notesubject']) || !empty($_POST['notebody']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
		{
			global $current_user;
			$newpost['post_title'] = sanitize_text_field(stripslashes($_POST['notesubject']));
			$newpost['post_content'] = wp_kses_post(rsvpautog(stripslashes($_POST['notebody'])));
			$newpost['post_type'] = 'post';
			$newpost['post_status'] = sanitize_text_field($_POST['status']);
			$newpost['post_author'] = $current_user->ID;
			$chosen = wp_insert_post( $newpost );
		}
		update_post_meta($post_id,sanitize_text_field($_POST['notekey']),$chosen);	
	}
	$args = array('post_id' => $post_id);
	$cron_checkboxes = array("cron_active", "cron_mailchimp", "cron_members", "cron_preview");
	foreach($cron_checkboxes as $check)
		{
			$cron[$check] = (isset($_POST[$check])) ? sanitize_text_field($_POST[$check]) : 0;
		}
	$cron['cron_to'] = sanitize_text_field($_POST['cron_to']);
	//clear if previously set

	wp_clear_scheduled_hook( 'rsvpmaker_cron_email', $args );
	wp_clear_scheduled_hook( 'rsvpmaker_cron_email_preview', $args );
	update_post_meta($post_id,'rsvpmaker_cron_email',$cron);

	if($cron["cron_active"] == '1')
		{
			$cron_fields = array("cronday", "cronhour", "cronrecur","cron_condition");
			foreach($cron_fields as $field)
				$cron[$field] = sanitize_text_field($_POST[$field]);
			$days = array('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday');
			$t = rsvpmaker_strtotime($days[$cron["cronday"]] .' '.$cron["cronhour"].':00');
			if($t < time())
				$t = rsvpmaker_strtotime('next '. $days[$cron["cronday"]] .' '.$cron["cronhour"].':00');
		}
	elseif(($cron["cron_active"] == 'relative') && !empty($_POST["cron_relative"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
		$t = (int) $_POST["cron_relative"];
	elseif(($cron["cron_active"] == 'rsvpmaker_strtotime') && !empty($_POST["cron_rsvpmaker_strtotime"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
		$t = rsvpmaker_strtotime(sanitize_text_field($_POST["cron_rsvpmaker_strtotime"]));
	}

	if(!empty($t))
		{
			if($cron["cron_preview"])
				{
					$preview = $t - ($cron["cron_preview"] * 3600);
				}
			else
				$preview = 0;
			if(empty($cron["cronrecur"]))
				{
					// single cron
					wp_schedule_single_event( $t, 'rsvpmaker_cron_email', $args );
					if($preview)
						wp_schedule_single_event( $preview, 'rsvpmaker_cron_email_preview', $args );
				}
			else
				{
					wp_schedule_event( $t, $cron["cronrecur"], 'rsvpmaker_cron_email', $args );
					if($preview)
						wp_schedule_event( $preview, $cron["cronrecur"], 'rsvpmaker_cron_email_preview', $args );
				}
		}
	else
		{
		delete_post_meta($post_id,'rsvpmaker_cron_email');
		wp_clear_scheduled_hook( 'rsvpmaker_cron_email', $args );
		wp_clear_scheduled_hook( 'rsvpmaker_cron_email_preview', $args );
		}
	header('Location: ' . site_url(sanitize_text_field($_SERVER['REQUEST_URI'])));
	die();
	}
}

function rsvpmailer_default_block_template_wrapper($content, $transactional = false) {
	if($transactional)
		$rsvpmailer_default_block_template = get_rsvpmailer_tx_block_template();
	else
		$rsvpmailer_default_block_template = get_rsvpmailer_default_block_template();
    if(!empty($rsvpmailer_default_block_template))
	{
		if(strpos($rsvpmailer_default_block_template,'<!-- wp:rsvpmaker/placeholder') !== false) {
			$content = str_replace('<!-- wp:rsvpmaker/placeholder', $content.'<!-- wp:rsvpmaker/placeholder', $rsvpmailer_default_block_template);
		}
		else {
		$temp = preg_replace('/<div[^>]+class="wp-block-rsvpmaker-emailcontent"[^>]*>/',"$0 <!--content-->",$rsvpmailer_default_block_template, 1);
		$content = str_replace('<!--content-->',$content,$temp);
		}
	}		
	return $content;
}

function rsvpevent_to_email () {
global $current_user, $rsvp_options, $email_context;

if(!current_user_can('edit_posts'))
	return;

if(!empty($_GET["rsvpevent_to_email"]) || !empty($_GET["post_to_email"]))
	{
		$email_context = true;
		if(!empty($_GET["post_to_email"]))
			$id = sanitize_text_field($_GET["post_to_email"]);
		elseif(isset($_GET["rsvpevent_to_email"]))
			$id = sanitize_text_field($_GET["rsvpevent_to_email"]);
		if(empty($id))
			return;
		else {
			$content_title = rsvpmaker_choice_to_email_content($id);
			$content .= $content_title['content'];
			$title = $content_title['title'];
		}
		$content = rsvpmailer_default_block_template_wrapper($content);
		$my_post['post_title'] = $title;
		$my_post['post_content'] = $content;
		$my_post['post_type'] = 'rsvpemail';
		$my_post['post_status'] = 'publish';
		$my_post['post_author'] = $current_user->ID;
		if($post_id = wp_insert_post( $my_post ) )
			{
			if(!empty($t))
				add_post_meta($post_id,'event_timestamp',$t);
			$loc = admin_url("post.php?action=edit&post=".$post_id);
			wp_safe_redirect($loc);
			exit;
			}
	}
	if(!empty($_GET["email_to_post"])) {
		$email = get_post(intval($_GET["email_to_post"]));
		$content = rsvpmailer_default_block_template_wrapper($email->post_content);
		$my_post['post_title'] = $email->post_title;
		$my_post['post_content'] = $content;
		$my_post['post_type'] = 'post';
		$my_post['post_status'] = 'draft';
		$my_post['post_author'] = $current_user->ID;
		if($post_id = wp_insert_post( $my_post ) )
			{
			$loc = admin_url("post.php?action=edit&post=".$post_id);
			wp_safe_redirect($loc);
			exit;
			}
}
}
function add_rsvpemail_caps() {
    // gets the administrator role
    $admins = get_role( 'administrator' );
    $admins->add_cap( 'edit_rsvpemail' ); 
    $admins->add_cap( 'edit_rsvpemails' ); 
    $admins->add_cap( 'edit_others_rsvpemails' ); 
    $admins->add_cap( 'publish_rsvpemails' ); 
    $admins->add_cap( 'read_rsvpemail' ); 
    $admins->add_cap( 'read_private_rsvpemails' ); 
    $admins->add_cap( 'delete_rsvpemail' );
	add_rsvpemail_caps_role('editor', true);
	add_rsvpemail_caps_role('manager', true);
}

function add_rsvpemail_caps_role($role, $publish = false) {
    // gets the administrator role
    $emailers= get_role( $role );
	if(!$emailers) return;
    $emailers->add_cap( 'edit_rsvpemail' ); 
    $emailers->add_cap( 'edit_rsvpemails' );
    $emailers->add_cap( 'edit_others_rsvpemails' ); 
    $emailers->add_cap( 'read_rsvpemail' ); 
    $emailers->add_cap( 'read_private_rsvpemails' ); 
    $emailers->add_cap( 'delete_rsvpemail' ); 
	if($publish)
    	$emailers->add_cap( 'publish_rsvpemails' ); 
}

function remove_rsvpemail_caps_role($role) {
    // gets the administrator role
    $emailers= get_role( $role );
    $emailers->remove_cap( 'edit_rsvpemail' ); 
    $emailers->remove_cap( 'edit_rsvpemails' );
    $emailers->remove_cap( 'edit_others_rsvpemails' ); 
    $emailers->remove_cap( 'read_rsvpemail' ); 
    $emailers->remove_cap( 'read_private_rsvpemails' ); 
    $emailers->remove_cap( 'delete_rsvpemail' ); 
   	$emailers->remove_cap( 'publish_rsvpemails' ); 
}

// Template selection
function rsvpmaker_email_template_redirect()
{

global $wp;
global $wp_query;

	if (isset($wp->query_vars["post_type"]) && ($wp->query_vars["post_type"] == "rsvpemail"))
	{
		if (have_posts())
		{
			include(WP_PLUGIN_DIR . '/rsvpmaker/rsvpmaker-email-template.php');
			die();
		}
		else
		{
			$wp_query->is_404 = true;
		}
	}
}

function rsvpmaker_text_version($content, $chimpfooter_text = '')
{
//match text links (not link around image, which would start with <)
$content = preg_replace('/<head.+<\/head>/s','',$content);
preg_match_all('/href="([^"]+)[^>]*>([^<]+)/',$content,$matches);
if(!empty($matches))
	{
	$content .= "\n\nLinks:\n\n";
		foreach($matches[1] as $index => $link)
			{
			$content .= $matches[2][$index] ."\n"; //anchor text	
			$content .= $link ."\n\n";
			}
	}
	$content = str_replace('<div',"\r\n<div",$content);
	$content = str_replace('<h',"\r\n<h",$content);
	$content = str_replace('<p',"\r\n<p",$content);
$text = trim(strip_tags($content));
$text = preg_replace("/[\r\n]{3,}/","\n\n",$text);

$text .= $chimpfooter_text;
return $text;
}

add_shortcode('rsvpmaker_blogs_by_email', 'rsvpmaker_blogs_by_email_shortcode');

function rsvpmaker_blogs_by_email_shortcode($atts) {

	if(isset($atts['email']))
		{
		$blog_urls = rsvpmaker_blogs_by_email($atts['email']);
		if(!empty($blog_urls)) {
				return '<p>' . implode('</p><p>',$blog_urls) . '</p>';

		}
			else
				return '<div class="">No blogs found for '.$atts['email'].'</div>';
		}
}

function rsvpmaker_blogs_by_email($email, $path = '/wp-admin/edit.php?post_type=rsvpemail') {
	$user = get_user_by('email',sanitize_email($email));
	if(empty($user))
		return array('WEB-DOMAIN-GOES-HERE'.$path);
	if (!is_multisite()) {
		$url = site_url().$path;
		$link = sprintf('<a href="%s">%s</a>', esc_url( $url ),  esc_html( $url ) );		
		return array($link);
	}
	$blog_urls = array();
	if(isset($email))
		{
		if(!empty($user))
		{
		$blogs = get_blogs_of_user($user->ID);
		if(!empty($blogs))
			{
			foreach($blogs as $blog)
				{
				$url = $blog->siteurl . $path;
				$blog_urls[] = sprintf('<a href="%s">%s</a>', esc_url( $url ),  esc_html( $url ) );
				}
			}
	}
	}
	if(empty($blog_urls))
		$blog_urls[] = 'WEB-DOMAIN-GOES-HERE'.$path;
	return $blog_urls;
}

function rsvpmaker_personalize_email($content,$to,$description = '', $post_id = 0) {
global $post;
if($post_id) {
	$post = get_post($post_id);
	$content = str_replace('/\*.{1,4}ARCHIVE.{1,4}\*/',get_permalink($post->ID),$content);
}
$content = rsvpmail_replace_email_placeholder($content, $to);
$pattern = '/\*\|SITELINKS:([^|]+)\|\*/';
$content = preg_replace_callback($pattern, function($matches) use ($to) {
    // $matches[0] contains the full matched string: "*|SITELINKS:/wp-admin/users.php|*"
    // $matches[1] contains just the first captured group: "/wp-admin/users.php"
    $path = $matches[1];
    $links = rsvpmaker_blogs_by_email($to, $path);
	if(empty($links))
		return '<p>No blog links found for '.$to.'</p>';
	return implode('<br /><br />',$links);
}, $content);
$content = preg_replace('/\*\|.+\|\*/','',$content); // not recognized, get rid of it.
$content = apply_filters('rsvpmaker_personalize_email',$content,$to);
return $content;
}

function rsvpmailer_submitted($html,$text,$postvars,$post_id,$user_id) {
	global $wpdb,$rsvp_options, $current_user;
	$sender_user = get_userdata($user_id);
	$recipients = array();
	$post = get_post($post_id);
	$mail['post_id'] = $post_id;
	$mail['html'] = $html;
	$from = $postvars["from_email"];
	printf('<p>from %s</p>',  esc_html( $from ) );
	update_post_meta($post_id,'rsvprelay_from',$from);
	update_post_meta($post_id,'rsvprelay_fromname',$postvars["from_name"]);

	$recipients = rsvpmaker_postvars_to_recipients($postvars);

    $bypass = rsvpmail_bypass();
    $bypass_recipients = array_intersect($recipients, $bypass);
    // Extract addresses from $recipients that are NOT in $bypass
    $recipients = array_diff($recipients, $bypass);

    if(!empty($bypass_recipients)) {
    // error_log('rsvpmailer_submitted bypass recipients '.var_export($bypass_recipients,true));
	$mail['subject'] = do_shortcode(get_the_title($post_id));
    $mail['from'] = $from;
    foreach($bypass_recipients as $to) {
            $mail['to'] = $to;
            $mail['html'] = rsvpmaker_personalize_email($html,$to);
            // error_log('rsvpmailer_submitted bypass email '.var_export($mail,true));
            rsvpmailer($mail,$bypass);
        }
    }

	if(!empty($recipients)) {
		if(rsvpmaker_postmark_is_active()) {
			$result = rsvpmaker_postmark_broadcast($recipients,$post_id);
			add_post_meta($post_id,'rsvprelay_sending',$recipients);
		}
		else {
			foreach($recipients as $email)
				add_post_meta($post_id,'rsvprelay_to',$email);
			}
	}

	if(isset($postvars['pending_post_promo']) || sizeof($recipients) > 10) {
		delete_post_meta($post_id,'pending_post_promo');
	}

	if(!empty($postvars["mailchimp"]) )
	{
	$chimp_options = get_option('chimp', array());
	$MailChimp = new MailChimpRSVP($chimp_options["chimp-key"]);
	$listID = sanitize_text_field($postvars["mailchimp_list"]);
	update_post_meta($post_id, "_email_list",$listID);
	$custom_fields["_email_list"][0] = $listID;
	$segment_opts = array();

	if(!empty($postvars["mailchimp_exclude_rsvp"]))
	{
	$event = (int) $postvars["mailchimp_exclude_rsvp"];	
	$sql = $wpdb->prepare("SELECT * 
	FROM  %i 
	WHERE  `event` = %d",$wpdb->prefix."rsvpmaker",$event);
	$results = $wpdb->get_results($sql);
	if(is_array($results))
	foreach($results as $row)
		$rsvped[] = array('field' => 'EMAIL','condition_type' => 'EmailAddress','op' => 'not','value' => $row->email);
	if(!empty($rsvped))
		$segment_opts = array('match' => 'all','conditions' => $rsvped );
	}

	$input = array(
					'type' => 'regular',
					'recipients'        => array('list_id' => $listID),
					'segment_opts'        => $segment_opts,
					'settings' => array('subject_line' => sanitize_text_field(stripslashes($postvars["subject"])),'from_email' => sanitize_text_field($postvars["from_email"]), 'from_name' => sanitize_text_field($postvars["from_name"]), 'reply_to' => sanitize_text_field($postvars["from_email"]))
	);

	$campaign = $MailChimp->post("campaigns", $input);
	if(!$MailChimp->success())
		{
		echo '<div>'. esc_html__( 'MailChimp API error','rsvpmaker').': '. esc_html($MailChimp->getLastError()).'</div>';
		return;
		}
	if(!empty($campaign["id"]))
	{
	//restore mailchimp template codes, stripped out for other purposes
	$html = str_replace('<!-- mailchimp -->','<a href="*|FORWARD|*">Forward to a friend</a> | <a href="*|UPDATE_PROFILE|*">Update your profile</a><br>',$html);
	$content_result = $MailChimp->put("campaigns/".$campaign["id"].'/content', array(
	'html' => $html, 'text' => $text) );
	if(!$MailChimp->success())
		{
		echo '<div>'. esc_html__( 'MailChimp API error','rsvpmaker').': '. esc_html($MailChimp->getLastError()).'</div>';
		return;
		}
	if(empty($postvars["chimp_send_now"]))
		{
		echo '<div>'. esc_html__( 'View draft on mailchimp.com','rsvpmaker').'</div>';
		}
	else // send now
		{
	$send_result = $MailChimp->post("campaigns/".$campaign["id"].'/actions/send');
	if($MailChimp->success())
		echo '<div>'. esc_html__( 'Sent MailChimp campaign','rsvpmaker').': '. esc_html($campaign["id"]).'</div>';
	else
		echo '<div>'. esc_html__( 'MailChimp API error','rsvpmaker').': '. esc_html($MailChimp->getLastError()).'</div>';
		}
	}

	}

	if(!empty($postvars))
		do_action("rsvpmaker_email_send_ui_submit",$postvars, $html, $text);

	// $unsubscribed is global, can be modified by action above
	if(!empty($unsubscribed))
	{
		/* translators: placeholder for number unsubscribed */
		printf( esc_html__( 'Skipped %d unsubscribed emails','rsvpmaker'),count($unsubscribed) );
	}

	//if any messages queued, make sure group email schedule is set
	if(get_post_meta($post->ID,'rsvprelay_to',true) && !wp_get_schedule('rsvpmaker_relay_init_hook') && !rsvpmaker_postmark_is_live())
		wp_schedule_event( time(), 'doubleminute', 'rsvpmaker_relay_init_hook' );
} //end rsvpmailer_submitted

//todo bypass
function rsvpmaker_postvars_to_recipients($postvars) {
	global $wpdb, $rsvpmaker_cron_context;
	$sending_to = [];
	if(1 == $rsvpmaker_cron_context) // preview
	{
		$recipients[] = $postvars["previewto"];
		echo '<p>Sending preview to '. esc_html($postvars["previewto"]).'</p>';
		return $recipients;
	}
	$post_id = $postvars['post_id'];
	$recipients = array();
	if(!empty($postvars["preview"])) {
		$recipients[] = $postvars["previewto"];
		echo '<p>Sending preview to '. esc_html($postvars["previewto"]).'</p>';
	}

if(!empty($postvars["attendees"]) && !empty($postvars["event"]) )
{
$sending_to[] = 'event attendees';
if($postvars["event"] == 'any')
{
$sql = $wpdb->prepare("SELECT DISTINCT email FROM %i", $wpdb->prefix."rsvpmaker");
$title = 'one of our previous events';	
}
else {
$event = (int) $postvars["event"];
$event_post = get_post($event);
$sql = $wpdb->prepare("SELECT * 
FROM  %i 
WHERE  `event` = %d ORDER BY  `email` ASC",$wpdb->prefix."rsvpmaker",$event);
$title = $event_post->post_title;
}
$results = $wpdb->get_results($sql);
if(!empty($results))
{
echo '<p>'. esc_html__( 'Looking up','rsvpmaker').' '.  esc_html__( 'event attendees','rsvpmaker').'</p>';
foreach($results as $row)
	{
	//todo bypass
	if($problem = rsvpmail_is_problem($row->email))
		{
			add_post_meta($post_id,'rsvpmail_blocked',$problem);
			continue;
		}
		$email = $row->email;
		if(!in_array( $email,$recipients))
			$recipients[] = $email;
	//add_post_meta($post_id,'rsvprelay_to',$row->email);
	}
}

}

if(!empty($postvars["rsvps_since"]) && !empty($postvars["since"]) )
{
if(!in_array('event_attendees',$sending_to))
	$sending_to[] = 'event attendees';
$since = (int) $postvars["since"];
$t = rsvpmaker_strtotime('-'.$since.' days');

$date = date('Y-m-d',$t);

$sql = $wpdb->prepare("SELECT DISTINCT email 
FROM %i WHERE `timestamp` > %s",$wpdb->prefix."rsvpmaker",$date);
$title = 'one of our previous events';

$results = $wpdb->get_results($sql);
if(!empty($results))
{
echo '<p>'. esc_html__( 'Looking up','rsvpmaker').' '. esc_html(sizeof($results)).' '.  esc_html__( 'RSVPs within the last ','rsvpmaker').' '. esc_html(sanitize_text_field($postvars["since"])).' days</p>';
foreach($results as $row)
	{
	if($problem = rsvpmail_is_problem($row->email))
		{
			add_post_meta($post_id,'rsvpmail_blocked',$problem);
			$unsubscribed[] = $row->email;
			continue;
		}
		$email = $row->email;
		if(!in_array( $email,$recipients))
			$recipients[] = $email;
	//add_post_meta($post_id,'rsvprelay_to',$row->email);
	}
}

}

if(!empty($postvars['custom_list'])) {
	preg_match_all ("/\b[A-z0-9][\w.+-]*@[A-z0-9][\w\-\.]+\.[A-z0-9]{2,6}\b/", sanitize_textarea_field($postvars['custom_list']), $emails);
	if(!empty($emails[0]))
	{
		$sending_to[] = 'custom list';
		$from = (isset($postvars["user_email"])) ? $sender_user->user_email : $postvars["from_email"];
		update_post_meta($post_id,'rsvprelay_fromname',stripslashes($postvars["from_name"]));
		foreach($emails[0] as $email)
			{
			if( $problem = rsvpmail_is_problem($email) )
				{
					$unsubscribed[] = $email;
					add_post_meta($post_id,'rsvpmail_blocked',$problem);
					continue;
				}
			if(!empty($postvars['add_to_list']))
				rsvpmaker_guest_list_add($email,'','','',1);
			if(empty($recipients) || !in_array($email,$recipients))
				$recipients[] = $email;
			//add_post_meta($post_id,'rsvprelay_to',$email);
			}					
	}
}

if(!empty($postvars["members"]))
{
$users = get_users('blog='.get_current_blog_id());
printf('<p>Looking up %s website members</p>',absint(sizeof($users)));
$from = (isset($postvars["user_email"])) ? $sender_user->user_email : $postvars["from_email"];
update_post_meta($post_id,'rsvprelay_fromname',stripslashes($postvars["from_name"]));
foreach($users as $user)
	{
	if( $problem = rsvpmail_is_problem($user->user_email) )
		{
			$unsubscribed[] = $user->user_email;
			add_post_meta($post_id,'rsvpmail_blocked',$problem);
			continue;
		}
		$email = $user->user_email;
		if(!in_array( $email,$recipients))
			$recipients[] = $email;
		//		add_post_meta($post_id,'rsvprelay_to',$user->user_email);
	}
$sending_to[] = 'members of '.sanitize_text_field($_SERVER['SERVER_NAME']);
}

if(!empty($postvars["rsvp_guest_list"]))
{
$from = (isset($postvars["user_email"])) ? $sender_user->user_email : $postvars["from_email"];
update_post_meta($post_id,'rsvprelay_fromname',stripslashes($postvars["from_name"]));
$segment_text = '';
if(!empty($postvars['segment'])) {
	$guests = get_rsvpmaker_email_segment(sanitize_text_field($postvars['segment']));
	$segment_text = ' ('.$postvars['segment'].')';
}
else
	$guests = get_rsvpmaker_guest_list();
$count = 0;
if(is_array($guests))
foreach($guests as $guest)
	{
	$email = $guest->email;
	if( $problem = rsvpmail_is_problem($guest->email) )
		{
			$unsubscribed[] = $guest->email;
			add_post_meta($post_id,'rsvpmail_blocked',$problem);
			continue;
		}
	$count++;
	$email = $guest->email;
	if(!in_array( $email,$recipients))
		$recipients[] = $email;
	//		add_post_meta($post_id,'rsvprelay_to',$guest->email);
	}
	printf('<p>Looking up %s members of the guest email list %s</p>',  esc_html( $count ),  esc_html( $segment_text ) );
	$sending_to[] = 'guest list';
}

if(!empty($postvars["network_members"]) && user_can($current_user->ID,'manage_network') )
{
$from = (isset($postvars["user_email"])) ? $sender_user->user_email : $postvars["from_email"];
update_post_meta($post_id,'rsvprelay_fromname',sanitize_text_field(stripslashes($postvars["from_name"])));
$users = $wpdb->get_results("SELECT user_email FROM $wpdb->users");
$sending_to[] = 'website network members';
printf('<p>Looking up website members</p>');
foreach($users as $user)
	{
	if($problem = rsvpmail_is_problem($user->user_email))
		{
			add_post_meta($post_id,'rsvpmail_blocked',$problem);
			$unsubscribed[] = $user->user_email;
			continue;
		}
	$email = $user->user_email;
	if(!in_array( $email,$recipients))
		$recipients[] = $email;
		//update_post_meta($post_id,'rsvprelay_to',$user->user_email);
	}
}
if(!empty($sending_to))
update_post_meta($post_id,'message_description', esc_html__( 'This message was sent from','rsvpmaker').' '.sanitize_text_field($_SERVER['SERVER_NAME']).' to '.implode(', ',$sending_to));

if(!empty($postvars["members_rsvp"]) && !empty($recipients))
{
$event = $postvars['members_rsvp_event'];
$rule = ($postvars["members_rsvp"] == 1) ? 'include' : 'exclude';
$emails = $recipients;
$recipients = array();
$count = 0;
foreach($emails as $email)
	{
	$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE LOWER(email) = LOWER(%s) AND event=%d',$wpdb->prefix . 'rsvpmaker', $email, $event );
	$row = $wpdb->get_row( $sql );
	if($row && 'exclude' == $rule)
		continue;
	if(!$row && 'include' == $rule)
		continue;
	$count++;
	$recipients[] = $email;
	//		add_post_meta($post_id,'rsvprelay_to',$user->user_email);
	}
	printf('<p>Filtering to %s by RSVP status (%s)</p>',  esc_html( $count ),  esc_html( $rule ) );
}
return array_unique($recipients);
}
add_shortcode('rsvpmaker_template_inline_test','rsvpmaker_template_inline_test');

function rsvpmaker_template_inline_test($atts) {
	if(is_admin())
		return;
	if(isset($atts['id']))
	$html = rsvpmaker_template_inline(intval($atts['id']));
	$text = get_post_meta(intval($atts['id']),'_rsvpmail_text',true);
	return $html . '<pre>'.$text.'</pre>';
}

function rsvpmailer_delayed_send($post_id,$user_id,$posthash, $postvars = null, $type='') {
	if(defined('RSVPMAKER_DEBUG') && RSVPMAKER_DEBUG) {
		error_log('rsvpmailer_delayed_send: '.$post_id.' '.$user_id.' '.$posthash);
	}
	if(empty($postvars))
		$postvars = get_post_meta($post_id,'scheduled_send_vars'.$posthash,true);
	if('pending_post_promo' == $type)
		$postvars['pending_post_promo'] = true;
	$epost = get_post($post_id);
	if($epost->post_status != 'publish')
		{
			if(defined('RSVPMAKER_DEBUG') && RSVPMAKER_DEBUG) {
					error_log('rsvpmailer_delayed_send not sent, post status='.$epost->post_status);
			}
			return;
		}
	$html = rsvpmaker_email_html($epost);
	$text = rsvpmaker_text_version($html);
	ob_start();
	$result = rsvpmailer_submitted($html,$text,$postvars,$post_id,$user_id);
	$result .= ob_get_clean();
	if(defined('RSVPMAKER_DEBUG') && RSVPMAKER_DEBUG) {
		error_log('rsvpmailer_delayed_send, rsvpmailer_submitted result: '.$result);
	}
}

add_action('rsvpmailer_delayed_send','rsvpmailer_delayed_send',10,3);

function rsvpmaker_email_send_ui($html, $text)
{
global $post;
global $custom_fields;
global $wpdb;
global $current_user;
global $rsvpmaker_cron_context;
global $rsvp_options;

if(!empty($rsvpmaker_cron_context))
	return;
$chimp_options = get_option('chimp', array());
$from_options = get_rsvpemail_from_settings();

$post_id = $post->ID;

ob_start();

if(isset($_POST['preview_text'])  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	update_post_meta($post->ID,'_rsvpmailer_preview',sanitize_text_field(stripslashes($_POST['preview_text'])));

if(!current_user_can('publish_rsvpemails') )
	return;

if(!empty($_POST["subject"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	{
		$subject = sanitize_text_field(stripslashes($_POST["subject"]));
		if($post->post_title != $subject)
		{
			$post->post_title = $subject;
			$postarr["ID"] = $post->ID;
			$postarr["post_title"] = $subject;
			$postarr['post_status'] = 'publish';
			wp_update_post($postarr);
		}
		elseif($post->post_status != 'publish')
		{
			$postarr["ID"] = $post->ID;
			$post->post_status = $postarr['post_status'] = 'publish';
			wp_update_post($postarr);
		}
	}

if(!empty($_POST["send_when"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
{
	$postvars = $_POST;
	//delete temporary log entries
	$wpdb->query("DELETE FROM $wpdb->postmeta WHERE `meta_key` LIKE 'rsvprelay_to_batch_done'");
	$postvars = array_map('sanitize_text_field',$postvars);
	$postvars['post_id'] = $post->ID;
	$posthash = crc32(var_export($postvars,true));
	$signature = array($post->ID,intval($current_user->ID),$posthash);
	add_post_meta($post->ID,'signatures',$signature);
	update_post_meta($post->ID,'rsvpmail_last_hash',$posthash);
	update_post_meta($post->ID,'scheduled_send_vars'.$posthash,$postvars);
}
elseif(!empty($_POST["send_when"])) {
	echo "<p>Postvars not saved, nonce error</p>";
}
if(isset($_POST['bigsend']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION )) {
	echo '<p>Big email broadcast confirmed!</p>';
	$posthash = get_post_meta($post->ID,'rsvpmail_last_hash',true);
	$postvars = get_post_meta($post->ID,'scheduled_send_vars'.$posthash,true);
}
if(!empty($posthash))
	$signature = array($post->ID,$current_user->ID,$posthash);

if(!empty($postvars)) {
	$manage_network = current_user_can('manage_network');
	$recipients = rsvpmaker_postvars_to_recipients($postvars);
	$size = sizeof($recipients);
	if($size > 20) {
		$sample = implode(', ',array_slice($recipients, 0, 20)).' ... ';
	}
	else
		$sample = implode(', ',$recipients);
	if($size > 100 && empty($_POST['bigsend'])) {
		//better get confirmation
		$bigsend_prompt = '<div style="border: medium solid red; padding: 10px; margin-bottom: 20px;">';
		$bigsend_prompt .= sprintf('<h3>Confirmation Required</h3><p>Email broadcasts to more than 100 emails require confirmation. This list is %d, including %s. Do you wish to proceed?</p>',  esc_html( $size ),  esc_html( $sample ) );
		$bigsend_prompt .= sprintf('<form id="confirmation" method="post" action="%s"><input type="hidden" name="bigsend" value="1"><button onclick="this.style=\'display:none;\';document.getElementById(\'status\').innerHTML=\'Sending ...\';">Confirm</button><div id="status"></div>',esc_url(get_permalink()));
		$bigsend_prompt .= wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false );
		$bigsend_prompt .= '</form>';
		$bigsend_prompt .= '</div>';
		$bigsend_prompt = apply_filters('rsvpmail_bigsend_prompt',$bigsend_prompt,get_current_blog_id(),$size);
		echo wp_kses($bigsend_prompt,dcarr_kses_form());
	}
	elseif(!empty($postvars["send_check"]) && empty($_POST['send_confirmed'])) {
		//better get confirmation
		$bigsend_prompt = '<div style="border: medium solid red; padding: 10px; margin-bottom: 20px;">';
		$bigsend_prompt .= sprintf('<h3>Confirmation Required</h3><p>If confirmed, this email will be sent to %d recipients including %s. Do you wish to proceed?</p>',  esc_html( $size ),  esc_html( $sample ) );
		$bigsend_prompt .= sprintf('<form id="confirmation" method="post" action="%s"><input type="hidden" name="send_confirmed" value="1"><button onclick="this.style=\'display:none;\';document.getElementById(\'status\').innerHTML=\'Sending ...\';">Confirm</button><div id="status"></div>',esc_url(get_permalink()));
		$bigsend_prompt .= wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false );
		$bigsend_prompt .= '</form>';
		$bigsend_prompt .= '</div>';
		$bigsend_prompt = apply_filters('rsvpmail_bigsend_prompt',$bigsend_prompt,get_current_blog_id(),$size);
		echo wp_kses($bigsend_prompt,dcarr_kses_form());
	}
	elseif('now' == $postvars["send_when"]) {
		echo "<p>Size of list ". esc_html($size)."</p>";
			rsvpmailer_delayed_send($post->ID, $current_user->ID, $posthash, $postvars);
	}
	elseif('schedule' == $postvars["send_when"])
	{
		$t = rsvpmaker_strtotime($postvars['send_date'].' '.$postvars['send_time']);
		wp_schedule_single_event( $t, 'rsvpmailer_delayed_send', $signature);
		printf('<p><em>Scheduling to send at %s to %s recipients.</em></p>', esc_html(rsvpmaker_date($rsvp_options['short_date'].' '.$rsvp_options['time_format'],$t)),absint(sizeof($recipients)));
	}
	elseif('advanced' == $postvars["send_when"])
	{
	if( (isset($postvars["cron_active"]) || !empty($postvars["cron_relative"])) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
		$chosen = isset($postvars["chosen"]) ? (int) $postvars["chosen"] : 0; 
		if(empty($postvars['cronday']))
		{
			$cronday = (int) $postvars['cronday'];
			$days = array('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday');
			$day = $days[$cronday];
		}
		if(!empty($postvars['notesubject']) || !empty($postvars['notebody']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
		{
			global $current_user;
			$newpost['post_title'] = sanitize_text_field(stripslashes($postvars['notesubject']));
			$newpost['post_content'] = wp_kses_post(rsvpautog(stripslashes($postvars['notebody'])));
			$newpost['post_type'] = 'post';
			$newpost['post_status'] = sanitize_text_field($postvars['status']);
			$newpost['post_author'] = $current_user->ID;
			$chosen = wp_insert_post( $newpost );
		}		
		if(!empty($postvars['notekey']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )	
			update_post_meta($post_id,sanitize_text_field($postvars['notekey']),$chosen);
		$cron_checkboxes = array("cron_active", "cron_preview");
		foreach($cron_checkboxes as $check)
			{
				$cron[$check] = (isset($postvars[$check])) ? sanitize_text_field($postvars[$check]) : 0;
			}
		//clear if previously set
		wp_clear_scheduled_hook( 'rsvpmaker_cron_email', $signature );
		wp_clear_scheduled_hook( 'rsvpmaker_cron_email_preview', $signature );
		update_post_meta($post_id,'rsvpmaker_cron_email',$cron);

		if($cron["cron_active"] == '1')
			{
				$cron_fields = array("cronday", "cronhour", "cronrecur"); //,"cron_condition"
				foreach($cron_fields as $field)
					$cron[$field] = sanitize_text_field($postvars[$field]);
				$days = array('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday');
				$t = rsvpmaker_strtotime($days[$cron["cronday"]] .' '.$cron["cronhour"].':00');
				if($t < time())
					$t = rsvpmaker_strtotime('next '. $days[$cron["cronday"]] .' '.$cron["cronhour"].':00');
			}
		elseif(($cron["cron_active"] == 'relative') && !empty($postvars["cron_relative"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
			$t = (int) $postvars["cron_relative"];
		elseif(($cron["cron_active"] == 'rsvpmaker_strtotime') && !empty($postvars["cron_rsvpmaker_strtotime"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
			$t = rsvpmaker_strtotime(sanitize_text_field($postvars["cron_rsvpmaker_strtotime"]));
		}

		if(!empty($t))
			{
				if($cron["cron_preview"])
					{
						$preview = $t - ($cron["cron_preview"] * 3600);
					}
				else
					$preview = 0;
				if(empty($cron["cronrecur"]))
					{
						// single cron
						wp_schedule_single_event( $t, 'rsvpmaker_cron_email', $signature );
						if($preview)
							wp_schedule_single_event( $preview, 'rsvpmaker_cron_email_preview', $signature );
					}
				else
					{
						wp_schedule_event( $t, $cron["cronrecur"], 'rsvpmaker_cron_email', $signature );
						if($preview)
							wp_schedule_event( $preview, $cron["cronrecur"], 'rsvpmaker_cron_email_preview', $signature );
					}
			}
		else
			{
			delete_post_meta($post_id,'rsvpmaker_cron_email');
			wp_clear_scheduled_hook( 'rsvpmaker_cron_email', $signature );
			wp_clear_scheduled_hook( 'rsvpmaker_cron_email_preview', $signature );
			}
		}
	}//end send_when advanced
}

$permalink = get_permalink($post->ID);
if(isset($_GET['scheduling']))
	$permalink = add_query_arg('scheduling',1,$permalink);
$edit_link = get_edit_post_link($post->ID);
$events_dropdown = rsvpmaker_get_events_dropdown ();
$queued = get_post_meta($post->ID,'rsvprelay_to');
$delayed = wp_next_scheduled( 'rsvpmailer_delayed_send' );
if($delayed) {
	printf('<p>Scheduled to send at %s</p>', esc_html(rsvpmaker_date($rsvp_options['short_date'].' '.$rsvp_options['time_format'],$delayed)));
}
if($queued) {
	rsvpmaker_relay_queue();
	//make sure this is turned on
	update_option('rsvpmaker_discussion_active',true);
	if(!wp_next_scheduled('rsvpmaker_relay_init_hook') && !rsvpmaker_postmark_is_active())
		wp_schedule_event( time(), 'doubleminute', 'rsvpmaker_relay_init_hook' );
	$queued = get_post_meta($post->ID,'rsvprelay_to');
	if($queued) {
		//if more in queue
		printf('<p>%d emails queued to send (<a href="%s">Refresh</a>)</p>',absint(sizeof($queued)),esc_url($permalink));
		if(isset($_GET['show_log']))
			printf('<p>%s</p>', esc_html(implode(', ',$queued)));
	}
}
$sent = get_post_meta($post->ID,'rsvpmail_sent');
$blocked = get_post_meta($post->ID,'rsvpmail_blocked');
if($sent && !rsvpmaker_postmark_is_active()) {
	printf('<p>%d emails sent, %d blocked (<a href="%s">Refresh</a> | <a href="%s">Show Addresses</a>)</p>',absint(sizeof($sent)),absint(sizeof($blocked)),esc_url($permalink),esc_url(add_query_arg('show_log',1,$permalink)));
	if(isset($_GET['show_log'])){
		printf('<p>%s</p>',wp_kses_post(implode('<br>',$sent)));
		printf('<p>%s</p>',wp_kses_post(implode('<br>',$blocked)));
	}
}
if(!isset($postvars))
{
	$mailchimp_sent = get_post_meta($post->ID,'rsvp_mailchimp_sent');
	if($mailchimp_sent)
		printf('<p>%s</p>',wp_kses_post(implode(', ',$mailchimp_sent)));	
}

$cronpostvars = get_post_meta($post->ID,'scheduled_send_vars',true);
if(empty($cronpostvars))
	$cronpostvars = array();
?>
<div style="width: 150px; float:right;"><button onclick="hideControls()">Hide Controls</button></div>
<form method="post" id="emailui" action="<?php echo esc_attr($permalink); ?>">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
<table>
<tr><td><?php  esc_html_e('Subject','rsvpmaker');?>:</td><td><input type="text"  size="50" name="subject" value="<?php echo esc_attr($post->post_title); ?>" /></td></tr>
<?php 

$from_name =  (isset($custom_fields["_email_from_name"]) && isset($custom_fields["_email_from_name"][0])) ? esc_attr($custom_fields["_email_from_name"][0]) : esc_attr($from_options["email-name"]);
$from_email = (isset($custom_fields["_email_from_email"][0])) ? esc_attr($custom_fields["_email_from_email"][0]) : esc_attr($from_options["email-from"]);
if(empty($from_email))
	$from_email = $current_user->user_email;
?>
<tr><td><?php  esc_html_e('From Name','rsvpmaker');?>:</td><td><input type="text"  size="50" name="from_name" value="<?php echo esc_attr($from_name); ?>" /></td></tr>
<tr><td><?php  esc_html_e('From Email','rsvpmaker');?>:</td><td><input type="text" size="50"  name="from_email" value="<?php echo esc_attr($from_email); ?>" />
</td></tr>
<?php
if(current_user_can('manage_options')) {
	if(empty($from_options["mailing_address"])) {
		printf('<tr><td></td><td><em><a href="%s">%s</a> ',esc_url(admin_url('options-general.php?page=rsvpmaker_settings&tab=email')), esc_html__( 'Set default addressing options'));
		echo '<br><strong>'. esc_html__( 'Recommended: add a physical mailing address','rsvpmaker').'</strong>';
	echo '</td></tr>';
	}
}
?>
<tr><td><?php  esc_html_e('Preview Text','rsvpmaker');?>:</td><td><input type="text" size="50"  name="preview_text" value="<?php echo esc_attr(rsvpmailer_preview(array())); ?>" />
</td></tr>
</table>
<?php
if(!empty($chimp_options["chimp-key"]))
{
?>
<div id="mailchimp-option">
<input type="checkbox" name="mailchimp" onclick="hideNonChimp()" value="1" <?php if(isset($_GET['mailchimp']) || !empty($cronpostvars['mailchimp'])) echo ' checked="checked" '; ?> > <?php  esc_html_e('MailChimp list','rsvpmaker');?> <select name="mailchimp_list">
<?php
$chosen = (isset($custom_fields["_email_list"][0])) ? $custom_fields["_email_list"][0] : $chimp_options["chimp-list"];
echo wp_kses( rsvpmaker_mailchimp_list_dropdown($chimp_options["chimp-key"], $chosen), dcarr_kses_form() );
?>
</select> <select name="chimp_send_now"><option value="1"><?php  esc_html_e('Create and Send','rsvpmaker'); ?></option><option value="" <?php if(isset($postvars["mailchimp"]) && empty($postvars["chimp_send_now"])) echo ' selected="selected" '; ?> ><?php  esc_html_e('Save as draft on mailchimp.com','rsvpmaker'); ?></option></select>
</div>
<?php
}
?>
<div id="nonchimp">
<div><input type="checkbox" id="preview" name="preview" value="1" <?php if(!empty($cronpostvars['preview'])) echo 'checked="checked"'; ?> > <?php  esc_html_e('Preview to','rsvpmaker');?>: <input style="width: 300px;" type="text" name="previewto" id="previewto" value="<?php echo esc_attr($current_user->user_email); ?>" />
<br><em>Send yourself a test first to check email formatting.</em>
</div>
<div><input type="checkbox" name="members" value="1" <?php if(isset($_GET['list']) && ($_GET['list'] == 'members') || !empty($cronpostvars['members'])) echo 'checked="checked"'; ?> > <?php  esc_html_e('Website members','rsvpmaker');?></div>
<div>
<input type="checkbox" name="rsvp_guest_list" value="1" <?php if(!empty($cronpostvars['rsvp_guest_list'])) echo ' checked="checked" '; ?> > RSVP Mail Email List <?php rsvpmaker_email_segments_dropdown(); ?>
</div>
<div><input type="checkbox" name="attendees" id="attendees" value="1" <?php if(!empty($cronpostvars['attendees'])) echo ' checked="checked" '; ?> > <?php  esc_html_e('Signed Up or Past Attendees','rsvpmaker');?> <select name="event" id="event"><option value=""><?php  esc_html_e('Select Event','rsvpmaker');?></option><option value="any"><?php  esc_html_e('Any event','rsvpmaker');?></option><?php echo wp_kses($events_dropdown, dcarr_kses_form()); ?></select></div>
<details>
<summary>More Options</summary>
<div><?php  esc_html_e('Custom List','rsvpmaker');?><br /><textarea name="custom_list" rows="3" cols="80"></textarea><br /><input type="checkbox" name="add_to_list" value="1"> <?php  esc_html_e('Add Custom List emails to active email list','rsvpmaker');?></div>
<?php if(is_multisite() && current_user_can('manage_network') && (get_current_blog_id() == 1)) {
?>
<div style="border: thin dotted red;"><strong>Network Administrator Only:</strong><br /> 
<input type="checkbox" name="network_members" value="1" <?php if(!empty($cronpostvars['network_members'])) echo ' checked="checked" '; ?> > <?php  esc_html_e('All users','rsvpmaker');?>
</div>
<?php
} ?>
<div><input type="checkbox" name="rsvps_since" value="1" <?php if(!empty($cronpostvars['rsvps_since'])) echo ' checked="checked" '; ?> > <?php  esc_html_e('RSVPs more recent than ','rsvpmaker');?> <input style="width: 50px;" type="text" name="since" value="30" /> <?php  esc_html_e('Days','rsvpmaker');?></div>
<?php
do_action("rsvpmaker_email_send_ui_options");
?>
<div style="padding: 10px; border: medium solid #000;">
<p><strong>EXCLUDE Recipients</strong> For any of the above (not Mailchimp), send ONLY to list members who<br>
<input type="radio" name="members_rsvp" value="1" <?php if(!empty($cronpostvars['members_rsvp']) && 1 == $cronpostvars['members_rsvp'] ) echo ' checked="checked" '; ?>>
<?php  esc_html_e('RSVP\'ed to the event specified below','rsvpmaker');?><br><input type="radio" name="members_rsvp" value="2" <?php if(!empty($cronpostvars['members_rsvp']) && 2 == $cronpostvars['members_rsvp'] ) echo ' checked="checked" '; ?> > <?php  esc_html_e('DID NOT RSVP to the event specified below','rsvpmaker');?><br><input type="radio" name="members_rsvp" value="0" checked="checked" > N/A
<br><select name="members_rsvp_event">
<option value="">Choose Event</option>
<?php
echo wp_kses( $events_dropdown, dcarr_kses_form() );
?>
</select>	
</p>
</div>
<?php
if(isset($_GET['no_style'])) {
	$no_style = intval($_GET['no_style']);
	update_post_meta($post_id,'rsvpmail_no_style',$no_style);
}
else
	$no_style = get_post_meta($post->ID,'_rsvpmail_no_style',true);
if($no_style)
{
printf('<p><a href="%s?no_style=0"> %s</a></p>',esc_url(get_permalink($post->ID)), esc_html__( 'Include default styles','rsvpmaker'));
}
else {
printf('<p><a href="%s?no_style=1"> %s</a></p>',esc_url(get_permalink($post->ID)), esc_html__( 'Exclude default styles','rsvpmaker'));
}
?>
<div><input type="checkbox" name="send_check" value="1"> Prompt for list confirmation before sending</div>
<p><input type="radio" name="send_when" value="now" <?php if(!isset($_GET['post_id'])) echo 'checked="checked"'; ?>> Send Now <input type="radio" name="send_when" id="schedule" <?php if(isset($_GET['post_id'])) echo 'checked="checked"'; ?> value="schedule" > Schedule for <input type="date" name="send_date" value="<?php echo esc_attr(rsvpmaker_date('Y-m-d')); ?>"> <input name="send_time" type="time" value="<?php echo esc_attr(rsvpmaker_date('H:i',strtotime('+1 hour'))); ?>"> <input type="radio" name="send_when" value="advanced" onclick="showCron()" > Advanced Scheduling </p>
<?php 
printf('<div id="cron_schedule_options" %s>',(isset($_GET['scheduling'])) ? '' : 'style="display:none"');
rsvpmaker_cron_schedule_options();
echo '</div>';
if('publish' != $post->post_status)
	printf('<p>Sending will change the post status from "%s" to "publish"</p>', esc_html($post->post_status));
?>
</details>
</div><!--end nonchimp -->
<p><button onclick="this.style='display:none';document.getElementById('sendbutton_status').innerHTML='Sending ...';"><?php  esc_html_e('Send','rsvpmaker');?></button><div id="sendbutton_status"></div> </p>
</form>
<script>
function hideControls() {
var x = document.getElementById("control-wrapper");
x.style.display = "none";
x = document.getElementById("rsvpm-admin");
x.style.display = "none";
}
function hideNonChimp() {
var x = document.getElementById("nonchimp");
x.style.display = "none";
}

function showCron() {
var x = document.getElementById("cron_schedule_options");
x.style.display = "block";
}
document.getElementById("event").addEventListener("change", () => {document.getElementById("attendees").checked = true;});
document.getElementById("previewto").addEventListener("change", () => {document.getElementById("preview").checked = true;});

// Check schedule radio button when date or time fields are focused
document.querySelector('input[name="send_date"]')?.addEventListener("focus", () => {document.getElementById("schedule").checked = true;});
document.querySelector('input[name="send_time"]')?.addEventListener("focus", () => {document.getElementById("schedule").checked = true;});
</script>
<?php

if(isset($_GET['cancel']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
{
	foreach(explode('-',$_GET['cancel']) as $item)
		$signature[] = intval($item);
	wp_clear_scheduled_hook( 'rsvpmaker_cron_email', $signature );
	wp_clear_scheduled_hook( 'rsvpmaker_cron_email_preview', $signature );
	wp_clear_scheduled_hook( 'rsvpmailer_delayed_send', $signature );
	printf('<p>Cancelling scheduled email %s</p>',wp_kses_post(implode('-',$signature)));
}

$signatures = get_post_meta($post->ID,'signatures');
foreach($signatures as $signature) {
	$cancel = add_query_arg('cancel',implode('-',$signature),get_permalink()).'&' . RSVPMAKER_NONCE_FIELD . '='.wp_create_nonce( RSVPMAKER_NONCE_ACTION );
	//
	$next = wp_next_scheduled('rsvpmailer_delayed_send',$signature);
	if($next) {
		printf('<p>Scheduled send: %s | <a href="%s">cancel</a></p>', esc_html(rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$next)),esc_url($cancel));
	}
	$next = wp_next_scheduled('rsvpmaker_cron_email',$signature);
	if($next) {
		$recurrence = wp_get_schedule( 'rsvpmaker_cron_email',$signature );
		printf('<p>Scheduled send: %s %s | <a href="%s">cancel</a></p>', esc_html(rsvpmaker_date($rsvp_options['long_date'].' '.$rsvp_options['time_format'],$next)), esc_html($recurrence),esc_url($cancel));
	}	
}

rsvpmailer_post_promo_summary();

rsvpmaker_cron_email_preview_now();
$ts = rsvpmaker_next_scheduled($post->ID);
if($ts)
	echo '<p>Scheduled broadcast: '. esc_html($ts).'</p>';
show_rsvpmaker_postmark_status();
if(isset($_GET['meta']) && current_user_can('manage_options')) {
	echo '<pre>';
	print_r(get_post_meta($post->ID));
	echo '</pre>';
}
return sprintf('<div id="rsvpm-admin"><a href="%s">Edit</a> <a href="%s">New Email</a> <a href="%s">Newsletter Builder</a> <a href="%s">Design Templates</a> <a href="%s">Email Menu</a> <a href="%s">Dashboard</a> <a href="%s">View Site</a></div><div id="control-wrapper" ><h5>RSVP Mail Controls</h5>%s</div>',esc_url(get_edit_post_link($post->ID)), esc_url(admin_url('post-new.php?post_type=rsvpemail')), esc_url(admin_url('admin.php?page=email_get_content')), esc_url(admin_url('admin.php?page=rsvpmaker_email_template')), esc_url(admin_url('edit.php?post_type=rsvpemail')), esc_url(admin_url()), esc_url(site_url()), ob_get_clean());
}


	

function rsvpmail_candidate_templates($alt_template = false) {
	global $wpdb;
	if($alt_template)
		$sql = "SELECT * FROM $wpdb->posts JOIN $wpdb->postmeta ON $wpdb->posts.ID = $wpdb->postmeta.post_id WHERE meta_key='alt_template' and meta_value=1 ORDER BY ID DESC";
	else
		$sql = "SELECT * FROM $wpdb->posts WHERE post_content LIKE '%wp-block-rsvpmaker-emailcontent%' and post_status='publish' and post_type='rsvpemail' ORDER BY ID DESC";
	$candidates = $wpdb->get_results($sql);
	if(empty($candidates))
		$candidates = array();
	return $candidates;
}

function rsvpmaker_email_template () {
?>
<style>
.currentdefault {
	margin: 10px;
	border: thin dotted #000;
	padding: 10px;
	background-color: #fff;
}
textarea {
	width: 80%;
}

</style>
<?php rsvpmaker_admin_heading( esc_html__( 'RSVPMaker Email Design Templates','rsvpmaker'),__FUNCTION__); ?>
<?php
if(!empty($_POST[ RSVPMAKER_NONCE_FIELD ])  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
{
	$reset_default_template = ! empty( $_POST['reset_default_template'] );
	$reset_tx_template = ! empty( $_POST['reset_tx_template'] );

	if ( $reset_default_template ) {
		delete_option( 'rsvpmailer_default_block_template' );
		get_rsvpmailer_default_block_template(); //regenerate the default template if the default template is reset
	} elseif ( ! empty( $_POST['newtemplate'] ) ) {
		update_option( 'rsvpmailer_default_block_template', intval( $_POST['newtemplate'] ) );
	}

	if ( $reset_tx_template ) {
		delete_option( 'rsvpmailer_tx_block_template' );
		get_rsvpmailer_tx_block_template(); //regenerate the transactional template if the transactional template is reset
	} elseif ( ! empty( $_POST['txtemplate'] ) ) {
		update_option( 'rsvpmailer_tx_block_template', intval( $_POST['txtemplate'] ) );
	}

if(!empty($_POST['alt_template']) )
{
	update_post_meta(intval($_POST['alt_template']),'alt_template',1);
}
if(isset($_POST['welcome']))
	update_option('rsvpmaker_guest_email_welcome',intval($_POST['welcome']));

}

$candidates = rsvpmail_candidate_templates();
$options = '';
foreach($candidates as $candidate) {
	$options .= sprintf('<option value="%d">%s %s</option>', esc_attr( $candidate->ID ),  esc_html( $candidate->post_title ),  esc_html( $candidate->post_modified ) );
}
?>
<p style="text-align: center;"><strong>Jump to: </strong> <a href="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template#emailtemplates') ) ?>">Email Templates</a> | <a href="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template#customcss') ) ?>">Custom CSS</a></p>
<p>Use this screen to change your default email template for newsletters and other broadcasts, your transactional template (for messages such as RSVP Confirmations), and any alternate designs you may use from time to time. You can see previews of your current <a href="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template#emailtemplates') ) ?>">Email Templates</a> and add any <a href="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template#customcss') ) ?>">Custom CSS</a> you would like used with your messages. Codes like *|EMAIL|* are MailChimp template codes, also used by RSVPMaker independent of WordPress. Including an unsubscribe link and information about who is responsible for messages sent from your website is important for regulatory compliance.</p>
<?php
if(!empty($options)) {
?>
<form id="email_style" name="email_style" method="post" action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template') ); ?>">
<?php
	$options = '<option value="">'. esc_html__( 'Choose Message','rsvpmaker').'</option>'.$options;
	$default = rsvpmaker_post_option_by_setting('rsvpmailer_default_block_template');
	echo "<p>". esc_html__( 'Template for Editor','rsvpmaker')."<br><select name=\"newtemplate\">".wp_kses($default, dcarr_kses_form())." ".wp_kses($options, dcarr_kses_form())."</select></p>";
	$default = rsvpmaker_post_option_by_setting('rsvpmailer_tx_block_template');
	echo "<p>". esc_html__( 'Template for Transactional Messages','rsvpmaker')."<br><select name=\"txtemplate\">".wp_kses($default, dcarr_kses_form())." ".wp_kses($options, dcarr_kses_form())."</select>
	<br>Example: RSVP confirmation messages.
	</p>";
	$welcome = rsvpmaker_post_option_by_setting('rsvpmaker_guest_email_welcome');
	echo "<p>". esc_html__( 'Welcome Message','rsvpmaker')."<br><select name=\"welcome\">".wp_kses($welcome, dcarr_kses_form())." ".wp_kses($options, dcarr_kses_form())."</select>
	<br>Optional: send to new members of list upon registration
	</p>";
	echo "<p>". esc_html__( 'Add Alternate Templates','rsvpmaker')."<br><select name=\"alt_template\">".wp_kses($options, dcarr_kses_form())."</select>
	<br>Example: a newsletter template containing a latest posts block that you use, but not all the time.";
	$candidates = rsvpmail_candidate_templates(true);
foreach($candidates as $candidate) {
	$alts[] = sprintf('<a href="%s">%s</a>', esc_url( admin_url( 'post.php?post=' . $candidate->ID . '&action=edit' ) ),  esc_html( $candidate->post_title . ' ' . $candidate->post_modified ) );
}
if(!empty($alts)) {
	echo '<br>Previously registered: '.wp_kses_post(implode(', ',$alts));
}
echo "</p>\n";
wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
global $rsvp_options;
$from_options = get_rsvpemail_from_settings();
if(empty($from_options['mailing_address']))
	printf('<p><strong>%s</strong></p>', esc_html__( 'A physical mailing address should be entered in in RSVPMaker Mailing List settings.','rsvpmaker'));
?>
<p>
<button><?php  esc_html_e('Save','rsvpmaker');?></button>
</p>
</form>
<div>
<form method="post" action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template') ); ?>" style="display: inline-block; margin-right: 10px;">
	<input type="hidden" name="reset_default_template" value="1" />
	<?php echo wp_kses(wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false ), dcarr_kses_form()); ?>
	<button type="submit"><?php  esc_html_e('Reset default template','rsvpmaker');?></button>
</form>
<form method="post" action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template') ); ?>" style="display: inline-block;">
	<input type="hidden" name="reset_tx_template" value="1" />
	<?php echo wp_kses(wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false ), dcarr_kses_form()); ?>
	<button type="submit"><?php  esc_html_e('Reset transactional template','rsvpmaker');?></button>
</form>
</div>

<?php

$candidates = rsvpmail_candidate_templates(true);
$alt = '';
foreach($candidates as $candidate) {
	$alt .= sprintf('<option value="%d">%s %s</option>',$candidate->ID, $candidate->post_title, $candidate->post_modified);
}

$options = '<optgroup label="Templates">'.$alt.'</optgroup><optgroup label="Previous Emails">'.$options.'</optgroup>';

echo '<h2>'. esc_html('Create Based on Template or Previous Message','rsvpmaker').'</h2>';

printf('<form id="alt_template" name="alt_template" method="get" action="%s"><input type="hidden" name="post_type" value="rsvpemail"><select name="template">%s</select><button>Copy to New Message</button></form>',esc_url(admin_url('post-new.php')),wp_kses($options, dcarr_kses_form()));

}

echo '<h3 id="emailtemplates">Email Templates</h3>';

$content = rsvpmailer_default_block_template_wrapper('<p>Newsletter content goes here</p>', false);
$default_template_id = get_option( 'rsvpmailer_default_block_template');
$tx_template_id = get_option( 'rsvpmailer_tx_block_template');

if(!empty($content)) {
	printf('<p>Current default email template - <a href="%s">Edit</a></p><div class="currentdefault" id="currentdefault">%s</div><p></p>',esc_url(admin_url("post.php?post=$default_template_id&action=edit")),wp_kses(rsvpmail_filter_style($content), dcarr_kses_form()));
}

$content = rsvpmailer_default_block_template_wrapper('<p>Notifications content goes here</p>', true);
if(!empty($content))
	printf('<p>Current transactional template - <a href="%s">Edit</a></p><div id="currenttx"  class="currentdefault" >%s</div><p></p>',esc_url(admin_url("post.php?post=$tx_template_id&action=edit")),wp_kses_post(rsvpmail_filter_style($content)));

$welcome = get_option('rsvpmaker_guest_email_welcome');
if($welcome)
{
	$welcome_post = get_post($welcome);
	printf('<p>Current welcome message</p><div id="currentwelcome"  class="currentdefault" >%s</div>','<p><a href="'.esc_url(admin_url("post.php?post=$welcome&action=edit")).'">'. esc_html__( 'Edit','rsvpmaker').'</a></p>'.wp_kses_post(rsvpmaker_email_html($welcome_post)));
}

$candidates = rsvpmail_candidate_templates(true);
foreach($candidates as $candidate) {
	printf('<p>Alternate template %s</p><div  class="currentdefault" >%s</div>', esc_html($candidate->post_title),'<p><a href="'.esc_url(admin_url("post.php?post=$candidate->ID&action=edit")).'">'. esc_html__( 'Edit','rsvpmaker').'</p>'.wp_kses_post(rsvpmaker_email_html($candidate)));
}

if(isset($_POST['rsvpmaker_email_base_font'])) {
	$rsvpmaker_email_base_font = stripslashes(sanitize_text_field($_POST['rsvpmaker_email_base_font']));
	update_option('rsvpmaker_email_base_font',$rsvpmaker_email_base_font);	
}
else
	$rsvpmaker_email_base_font = get_option('rsvpmaker_email_base_font');

if(isset($_POST['rsvpmaker_custom_email_tag_styles']))
{
	foreach($_POST['rsvpmaker_custom_email_tag_styles'] as $index => $value) {
		$rsvpmaker_custom_email_tag_styles[$index] = sanitize_text_field($value);
	}
	update_option('rsvpmaker_custom_email_tag_styles',$rsvpmaker_custom_email_tag_styles);
}
else 
	$rsvpmaker_custom_email_tag_styles = get_option('rsvpmaker_custom_email_tag_styles');

if(isset($_POST['custom_style_input'])){
	$custom = stripslashes(sanitize_textarea_field($_POST['custom_style_input']));
	$custom_style_array = rsvpmaker_css_to_array($custom);
	update_option('rsvpmaker_email_custom_styles',$custom_style_array);
}
else {
	$custom_style_array = get_rsvpmail_custom_style_array();
}
$custom = '';
if(!empty($custom_style_array)) {
	$custom = '';
	foreach($custom_style_array as $class => $style)
		$custom .= '.'.$class.'{'.$style.';}'."\n";
	$custom = str_replace(';;',';',$custom);
}

if(empty($rsvpmaker_custom_email_tag_styles)) {
$rsvpmaker_custom_email_tag_styles = array();
$rsvpmaker_custom_email_tag_styles['p']='';
$rsvpmaker_custom_email_tag_styles['h1']='';
$rsvpmaker_custom_email_tag_styles['h2']='';
$rsvpmaker_custom_email_tag_styles['h3']='';
$rsvpmaker_custom_email_tag_styles['h4']='';
$rsvpmaker_custom_email_tag_styles['a']='color:darkblue';
}

printf( '<h3 id="customcss">%s</h3><p>%s</p><code>.my-custom-class{background-image:linear-gradient(red,yellow);padding-bottom:5px}</code><br>
<form id="custom_styles" name="custom_styles" method="post" action="%s"><textarea name="custom_style_input" rows="10">%s</textarea><br>
<label style="display:inline-block; width: 100px;">Base font</label> <input type="text" name="rsvpmaker_email_base_font" value="%s"> - set the base font to be used for all text unless otherwise specified<br />
Example: make the base body text font larger (headlines will be sized up proportionately)<br><code>font-size: 20px;</code><br>
Exemple: set the font size and font family<br><code>font-family: Verdana, sans-serif;font-size: 20px;</code><br>
<label style="display:inline-block; width: 100px;">CSS for p</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[p]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for h1</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[h1]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for h2</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[h2]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for h3</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[h3]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for h4</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[h4]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for table</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[table]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for td (table cell)</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[td]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for th (table header)</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[th]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for tr (table row)</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[tr]" value="%s" /><br>
<label style="display:inline-block; width: 100px;">CSS for a (link style)</label> <input type="text" name="rsvpmaker_custom_email_tag_styles[a]" value="%s" /><br>
%s
<button>Submit</button></form>',  esc_html(  esc_html__( 'Custom Inline Styles','rsvpmaker') ),  esc_html(  esc_html__( 'Add custom styles that will replace a single class in the format ','rsvpmaker') ), esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_email_template') ), esc_textarea( $custom ), esc_attr( $rsvpmaker_email_base_font ),
empty($rsvpmaker_custom_email_tag_styles['p']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['p'] ),
empty($rsvpmaker_custom_email_tag_styles['h1']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['h1'] ),
empty($rsvpmaker_custom_email_tag_styles['h2']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['h2'] ),
empty($rsvpmaker_custom_email_tag_styles['h3']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['h3'] ),
empty($rsvpmaker_custom_email_tag_styles['h4']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['h4'] ),
empty($rsvpmaker_custom_email_tag_styles['table']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['table'] ),
empty($rsvpmaker_custom_email_tag_styles['td']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['td'] ),
empty($rsvpmaker_custom_email_tag_styles['th']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['th'] ),
empty($rsvpmaker_custom_email_tag_styles['tr']) ? '' : esc_attr( $rsvpmaker_custom_email_tag_styles['tr'] ),
empty($rsvpmaker_custom_email_tag_styles['a']) ? 'color: darkblue;' : esc_attr( $rsvpmaker_custom_email_tag_styles['a'] ),

wp_kses( wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false ), dcarr_kses_form() ) );
echo '<p>Notes: customizations may not be reflected in the editor. If changing the font family, use <a href="https://www.w3schools.com/cssref/css_websafe_fonts.asp">web safe fonts</a> that do not rely on external stylesheets.</p>';

echo '<h2>Current Class-to-Style Conversions</h2><div style="background-color: #fff">';
$style_sub = rsvpmaker_get_style_substitutions();
foreach($style_sub as $index => $value) {
	printf('<p>class to CSS<code>.%s{%s}</code></p>', esc_html($index), esc_html($value));
	if(strpos($index,'lign'))
		printf('<div style="clear: both; border: thin solid #000;  font-size: 20px; %s">Aligned content</div><p>ipsum lorem ipsum lorem</p><p>ipsum lorem ipsum lorem</p>', esc_html($value));
	elseif(strpos($index,'background'))
		printf('<div style="clear: both; border: thin solid #000; font-size: 20px; %s">ipsum lorem ipsum lorem</div>', esc_html($value));
	elseif(strpos($index,'column'))
		printf('<div style="20px; %s">ipsum lorem ipsum lorem</div><div style="20px; %s">ipsum lorem ipsum lorem</div>', esc_html($value), esc_html($value));
	else
		printf('<div><span style="background-color: white; font-size: 20px; %s">Sample on white background</span> <span style="background-color: gray; font-size: 20px; %s">Sample on gray background</span> <span style="background-color: black; font-size: 20px; %s">Sample on black background</span></div>', esc_html($value), esc_html($value), esc_html($value));
}
echo '</div>';

} // end rsvpemail template form

function get_rsvpmail_custom_style_array() {
	$array = get_option('rsvpmaker_email_custom_styles');
	if(!is_array($array))
		$array = array();
	if(empty($array['rsvpmail-read-more']))
		$array['rsvpmail-read-more'] = 'display: inline-block; background-color: #ddd; border: thin solid #333; border-radius: 5px; padding: 10px; margin-top: 20px; margin-bottom: 20px;';
	if(empty($array['headline-link']))
		$array['headline-link'] = 'text-decoration: none;color:#2f4f4f !important;';
	return $array;
}

function rsvpmaker_post_option_by_setting($option_slug) {
	$option = '';
	$id = (int) get_option($option_slug);
	if($id) {
		$post = get_post($id);
		if($post)
			$option = sprintf('<option value="%d">%s</option>', esc_attr( $id ),  esc_html( $post->post_title ) );
	}
	return $option;
}	

function my_rsvpemail_menu() {
global $rsvp_options;

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Newsletter Builder",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "email_get_content";
$function = "rsvpmaker_email_get_content";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("RSVPMaker Email List",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "rsvpmaker_guest_list";
$function = "rsvpmaker_guest_list";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Unsubscribed List",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "unsubscribed_list";
$function = "rsvpmaker_unsubscribed_list";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Email Design Templates",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "rsvpmaker_email_template";
$function = "rsvpmaker_email_template";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Notification Templates",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "rsvpmaker_notification_templates";
$function = "rsvpmaker_notification_templates";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Scheduled Email",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "rsvpmaker_scheduled_email_list";
$function = "rsvpmaker_scheduled_email_list";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Extract Addresses",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "rsvpmaker_extract_email";
$function = "rsvpmaker_extract_email";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Email Inline Block Test",'rsvpmaker');
$menu_title = $page_title;
$capability = 'edit_others_rsvpemails';
$menu_slug = "rsvpmaker_email_inline_block_test";
$function = "rsvpmaker_email_inline_block_test";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Email Discussion Lists",'rsvpmaker');
$menu_title = $page_title;
$capability = 'manage_options';
$menu_slug = "rsvpmaker_email_handler_mailing_lists";
$function = "rsvpmaker_email_handler_mailing_lists";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

$parent_slug = "edit.php?post_type=rsvpemail";
$page_title = esc_html__("Forwarders",'rsvpmaker');
$menu_title = $page_title;
$capability = 'manage_options';
$menu_slug = "rsvpmaker_email_handler_forwarders";
$function = "rsvpmaker_email_handler_forwarders";

add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function);

if(rsvpmaker_postmark_is_active())
	add_submenu_page("edit.php?post_type=rsvpemail", 'Postmark Email Log', 'Postmark Email Log', 'manage_options', 'rsvpmaker_postmark_show_sent_log', 'rsvpmaker_postmark_show_sent_log');
else {
	$parent_slug = 'edit.php?post_type=rsvpemail';

	add_submenu_page(
		$parent_slug,
		 esc_html__( 'Group Email', 'rsvpmaker' ),
		 esc_html__( 'Group Email', 'rsvpmaker' ),
		'manage_options',
		'rsvpmaker_relay_manual_test',
		'rsvpmaker_relay_manual_test'
	);

	add_submenu_page(
		$parent_slug,
		 esc_html__( 'Group Email Log', 'rsvpmaker' ),
		 esc_html__( 'Group Email Log', 'rsvpmaker' ),
		'manage_options',
		'rsvpmaker_relay_queue_monitor',
		'rsvpmaker_relay_queue_monitor'
	);
}
}

function rsvpmaker_mailpoet_notice() {
	$screen = get_current_screen();
	if(strpos($screen->id,'mailpoet-newsletter-editor')) {
		echo '<div class="notice notice-info">';
		echo '<div><p><button id="showhide_mailpoet_shortcodes">Show RSVPMaker Shortcodes for MailPoet</button></p></div>';
		echo '<div id="rsvpmaker_mailpoet_shortcodes_notice">';
		rsvpmaker_mailpoet_shortcodes();
		echo '<div><p><button id="showhide_mailpoet_shortcodes2">Hide RSVPMaker Shortcodes for MailPoet</button></p></div>';
		echo '</div>';
		echo '</div>';
?>
<script>
jQuery(document).ready(function( $ ) {

$('#rsvpmaker_mailpoet_shortcodes_notice').hide();
var mailpoetshow = false;
function toggleMailPoetShort()  {
		if(mailpoetshow)
		{
			$('#showhide_mailpoet_shortcodes').text('Show RSVPMaker Shortcodes for MailPoet');
			$('#rsvpmaker_mailpoet_shortcodes_notice').hide();
			mailpoetshow = false;
		}
		else {
			$('#showhide_mailpoet_shortcodes').text('Hide RSVPMaker Shortcodes for MailPoet');
			$('#rsvpmaker_mailpoet_shortcodes_notice').show();
			mailpoetshow = true;
		}
}

$('#showhide_mailpoet_shortcodes').click( function() {
	toggleMailPoetShort();
}
);

$('#showhide_mailpoet_shortcodes2').click( function() {
	toggleMailPoetShort();
}
);

});
</script>
<?php
	} 
}

add_action('admin_notices','rsvpmaker_mailpoet_notice');

function rsvpmaker_email_block_test_samples() {
	$placeholder = esc_url('https://via.placeholder.com/1200x600.png?text=Sample+Image');
	return array(
		'Paragraph + Link' => '<!-- wp:paragraph -->\n<p>This is a standard paragraph with a <a href="https://example.com">sample link</a> for inline email testing.</p>\n<!-- /wp:paragraph -->',
		'Heading' => '<!-- wp:heading {"level":2} -->\n<h2>Sample Heading Block</h2>\n<!-- /wp:heading -->',
		'List' => '<!-- wp:list -->\n<ul><li>First list item</li><li>Second list item</li><li>Third list item</li></ul>\n<!-- /wp:list -->',
		'Quote' => '<!-- wp:quote -->\n<blockquote class="wp-block-quote"><p>Email-safe quote formatting test.</p><cite>WordPress Block Quote</cite></blockquote>\n<!-- /wp:quote -->',
		'Buttons' => '<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} -->\n<div class="wp-block-buttons is-layout-flex is-content-justification-center"><!-- wp:button {"backgroundColor":"vivid-cyan-blue"} --><div class="wp-block-button"><a class="wp-block-button__link has-vivid-cyan-blue-background-color has-background wp-element-button" href="https://example.com">Primary Action</a></div><!-- /wp:button --></div>\n<!-- /wp:buttons -->',
		'Image' => '<!-- wp:image {"sizeSlug":"large"} -->\n<figure class="wp-block-image size-large"><img src="'.$placeholder.'" alt="Sample"/></figure>\n<!-- /wp:image -->',
		'Table' => '<!-- wp:table -->\n<figure class="wp-block-table"><table><thead><tr><th>Column A</th><th>Column B</th></tr></thead><tbody><tr><td>Value 1</td><td>Value 2</td></tr></tbody></table></figure>\n<!-- /wp:table -->',
		'Columns' => '<!-- wp:columns -->\n<div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Left column content.</p><!-- /wp:paragraph --></div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>Right column content.</p><!-- /wp:paragraph --></div><!-- /wp:column --></div>\n<!-- /wp:columns -->',
		'Row (Group Flex)' => '<!-- wp:group {"layout":{"type":"flex","justifyContent":"center","flexWrap":"nowrap"}} -->\n<div class="wp-block-group is-layout-flex is-nowrap is-content-justification-center"><!-- wp:paragraph --><p>Row item one.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Row item two.</p><!-- /wp:paragraph --><!-- wp:buttons --><div class="wp-block-buttons is-layout-flex"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.com">Call to action</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div>\n<!-- /wp:group -->',
		'Media + Text' => '<!-- wp:media-text {"mediaPosition":"left","mediaType":"image"} -->\n<div class="wp-block-media-text is-stacked-on-mobile"><figure class="wp-block-media-text__media"><img src="'.$placeholder.'" alt="Media sample"/></figure><div class="wp-block-media-text__content"><!-- wp:paragraph --><p>Media/text block for email conversion testing.</p><!-- /wp:paragraph --></div></div>\n<!-- /wp:media-text -->',
		'Cover' => '<!-- wp:cover {"dimRatio":30,"isUserOverlayColor":true,"minHeight":260} -->\n<div class="wp-block-cover" style="min-height:260px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim" style="background-color:#000;opacity:0.3"></span><img class="wp-block-cover__image-background" alt="" src="'.$placeholder.'" data-object-fit="cover"/><div class="wp-block-cover__inner-container"><!-- wp:heading {"textAlign":"center"} --><h2 class="has-text-align-center">Cover headline</h2><!-- /wp:heading --><!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">Cover paragraph content for fallback testing.</p><!-- /wp:paragraph --></div></div>\n<!-- /wp:cover -->',
		'Separator + Spacer' => '<!-- wp:separator -->\n<hr class="wp-block-separator has-alpha-channel-opacity"/>\n<!-- /wp:separator --><!-- wp:spacer {"height":"30px"} -->\n<div style="height:30px" aria-hidden="true" class="wp-block-spacer"></div>\n<!-- /wp:spacer -->',
		'Group + Background' => '<!-- wp:group {"backgroundColor":"light-gray","textColor":"black","layout":{"type":"constrained"}} -->\n<div class="wp-block-group has-black-color has-light-gray-background-color has-text-color has-background"><!-- wp:paragraph --><p>Grouped content with background and text color classes.</p><!-- /wp:paragraph --></div>\n<!-- /wp:group -->',
		'Pullquote' => '<!-- wp:pullquote -->\n<figure class="wp-block-pullquote"><blockquote><p>Pullquote block sample.</p></blockquote></figure>\n<!-- /wp:pullquote -->',
	);
}

function rsvpmaker_email_inline_block_test() {
	if(!current_user_can('edit_others_rsvpemails')) {
		wp_die( esc_html__( 'You do not have permission to access this page.','rsvpmaker'));
	}
	$samples = rsvpmaker_email_block_test_samples();
	echo '<div class="wrap">';
	echo '<h1>Email Inline Block Test</h1>';
	echo '<p>Use this utility to regression-test conversion of core WordPress blocks into inline CSS for email output. Each sample is shown as normal rendered output and email-processed output using <code>rsvpmaker_email_html()</code>.</p>';
	echo '<p><strong>Email content area target:</strong> max-width 600px with padding and border.</p>';
	echo '<style>
	.rsvpmail-test-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 18px 0 30px 0; }
	.rsvpmail-test-panel { border: 1px solid #ccd0d4; background: #fff; padding: 10px; }
	.rsvpmail-test-preview { padding:5px; margin-left:auto; margin-right:auto; max-width:600px; border: thin solid gray; box-sizing:border-box; }
	.rsvpmail-test-preview .wp-block-buttons { margin: 1em 0; }
	.rsvpmail-test-preview .wp-block-button { display: inline-block; margin-right: 8px; margin-bottom: 8px; }
	.rsvpmail-test-preview .wp-block-button__link { display:inline-block; text-decoration:none; padding:10px 14px; border-radius:4px; background:#2271b1; color:#fff; }
	.rsvpmail-test-preview .wp-block-columns { display:flex; gap:12px; }
	.rsvpmail-test-preview .wp-block-column { flex:1; min-width:0; }
	.rsvpmail-test-preview .wp-block-group.is-layout-flex { display:flex; gap:12px; align-items:flex-start; }
	.rsvpmail-test-preview .wp-block-group.is-layout-flex > * { flex:0 1 auto; min-width:0; }
	.rsvpmail-test-preview .wp-block-media-text { display:grid; grid-template-columns: 1fr 1fr; gap: 12px; align-items:center; }
	.rsvpmail-test-preview .wp-block-media-text img,
	.rsvpmail-test-preview .wp-block-image img,
	.rsvpmail-test-preview .wp-block-cover img { max-width:100%; height:auto; display:block; }
	.rsvpmail-test-preview .wp-block-table table { width:100%; border-collapse: collapse; }
	.rsvpmail-test-preview .wp-block-table th,
	.rsvpmail-test-preview .wp-block-table td { border:1px solid #ccd0d4; padding:6px; }
	.rsvpmail-test-preview .wp-block-quote,
	.rsvpmail-test-preview .wp-block-pullquote blockquote { border-left:4px solid #ccd0d4; margin:0.5em 0; padding:0.25em 0.75em; }
	.rsvpmail-test-preview .wp-block-separator { border:0; border-top:1px solid #ccd0d4; }
	.rsvpmail-test-code { white-space: pre-wrap; word-break: break-word; background: #f6f7f7; border: 1px solid #dcdcde; padding: 8px; max-height: 280px; overflow: auto; font-size: 12px; }
	@media (max-width: 1000px) {
		.rsvpmail-test-grid { grid-template-columns: 1fr; }
		.rsvpmail-test-preview .wp-block-columns,
		.rsvpmail-test-preview .wp-block-media-text { display:block; }
	}
	</style>';

	foreach($samples as $label => $block_markup) {
		$block_markup = str_replace('\\n', "\n", $block_markup);
		$rendered_web = do_blocks($block_markup);
		$rendered_email = rsvpmaker_email_html($block_markup,0);
		echo '<hr />';
		echo '<h2>'. esc_html($label).'</h2>';
		echo '<div class="rsvpmail-test-grid">';
		echo '<div class="rsvpmail-test-panel">';
		echo '<h3>Web Render</h3>';
		echo '<div class="rsvpmail-test-preview">'.wp_kses_post($rendered_web).'</div>';
		echo '<h4>Source Block Markup</h4>';
		echo '<div class="rsvpmail-test-code">'. esc_html($block_markup).'</div>';
		echo '</div>';
		echo '<div class="rsvpmail-test-panel">';
		echo '<h3>Email Inline Render</h3>';
		echo '<div class="rsvpmail-test-preview">'.wp_kses_post($rendered_email).'</div>';
		echo '<h4>Email HTML Output</h4>';
		echo '<div class="rsvpmail-test-code">'. esc_html($rendered_email).'</div>';
		echo '</div>';
		echo '</div>';
	}

	echo '</div>';
}

function rsvpmaker_mailpoet_shortcodes() {
?>

<p>You can use standard <a href="https://rsvpmaker.com/knowledge-base/shortcodes/" target="_blank">RSVPMaker shortcodes</a> with a custom:prefix. For rsvpmaker_upcoming, rsvpmaker_next, and rsvpmaker_one, you can include a formatting attribtue, such as [custom:rsvpmaker_next format="compact"]<br />
Useful formatting codes for email ("excerpt" works well in most cases):
<br />format="excerpt" - shows the first few paragraphs, or all the content up to the more tag (if included), plus a link to read more and the RSVP button if active.
<br />format="compact" - just the headline, date and button (if RSVPs active).
<br />format="button_only" - embeds just the RSVP button
<br />format="embed_dateblock" - embeds just the date and time block
</p>
<textarea rows="10" style="width:80%;">
[custom:rsvpmaker_upcoming hideauthor="1" limit="5" days="14"] list upcoming events
[custom:event_listing show_time="1" title="Upcoming Events"] links with dates and titles of upcoming events
[custom:rsvpmaker_next format="excerpt"] next event
[custom:rsvpmaker_next rsvp_on="1" format="excerpt"] next event with RSVPs active
[custom:rsvpmaker_youtube url="YOUTUBE URL" link="LINK IF DIFFERENT"] display preview image of a youtube video, with to view
<?php
	$events = rsvpmaker_get_future_events(array('limit' => 20));
	foreach($events as $event) {
		printf('[custom:rsvpmaker_one post_id="%d" format="excerpt"] %s %s'."\n",absint($event->ID), esc_html($event->post_title), esc_html($event->date));
	}
echo '</textarea>';
}

function rsvpmaker_local_emails($blog_id) {
global $wpdb;
$table = $wpdb->prefix . "rsvpmaker";
$sql = $wpdb->prepare("SELECT DISTINCT email FROM %i", $table);
$local_emails = $wpdb->get_col($sql) ?: [];
$table = $wpdb->prefix . "rsvpmaker_guest_email";
$sql = $wpdb->prepare("SELECT DISTINCT email FROM %i", $table);
$list_emails = $wpdb->get_col($sql) ?: [];
$subdomain_users = get_users(array(
    'blog_id' => $blog_id,
    'fields'  => array('user_email')
));
$local_emails = array_map('strtolower', array_merge($local_emails, $list_emails, wp_list_pluck($subdomain_users, 'user_email')));
return $local_emails;
}

function rsvpmaker_unsubscribed_list () {
global $wpdb;
$table = $wpdb->base_prefix . "rsvpmailer_blocked";
$action = admin_url('edit.php?post_type=rsvpemail&page=unsubscribed_list');
if(is_multisite() && !current_user_can('manage_network')) {
	$blog_id = get_current_blog_id();
	$local_emails = rsvpmaker_local_emails($blog_id);
}

if(!empty($_POST) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
	if(!empty($_POST['remove'])) {	
	foreach($_POST['remove'] as $email) {
		rsvpmail_remove_problem($email);
		if(rsvpmaker_postmark_is_live())
			rsvpmaker_postmark_delete_supression($email);
	}
	}
	if(isset($_POST['problems']))
	{
	$code = sanitize_text_field($_POST['code']);
	preg_match_all ("/\b[A-z0-9][\w.-]*@[A-z0-9][\w\-\.]+\.[A-z0-9]{2,6}\b/", $_POST['problems'], $emails);
	$emails = $emails[0];
	foreach($emails as $email)
		{
			$email = strtolower($email);
			rsvpmail_add_problem($email,$code);
		}
	}
}

rsvpmaker_admin_heading( esc_html__( 'Unsubscribed and Blocked','rsvpmaker'),__FUNCTION__);

printf('<p>%s</p>', esc_html__( 'If recipients have clicked unsubscribe on a confirmation message or any other message sent directly from RSVPMaker (as opposed to via MailChimp) they will be listed here. You can also track messages that are being blocked by the recipient\'s ISP (not currently automated). You can manually remove emails from this list, but should only do so <strong><em>at the request of the recipient</em></strong>.','rsvpmaker'));

$results = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY code, ID DESC",$table));
printf('<form method="post" action="%s">',esc_url($action));
printf('<h2>Add Email Addresses as Unsubscribed Or Blocked</h2><form method="post" action="%s">
<p>
<textarea rows="5" cols="60" name="problems"></textarea>
<br><em>Separated by spaces or on separate lines</em>
</p>%s
<p>
<input type="radio" name="code" value="unsubscribed" checked="checked"> Unsubscribed
<input type="radio" name="code" value="blocked"> Blocked 
<input type="radio" name="code" value="bypass"> Bypass *
<button>Add</button>',esc_url($action),wp_kses( wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD, true, false ), dcarr_kses_form() ));

if(!empty($results))
{
echo '<table><tr><th>Unblock</th><th>Email</th><th>Issue</th><th>Message Types</th></tr>';
foreach($results as $row)
{
	if(!empty($local_emails) && !in_array($row->email, $local_emails))
		continue; //on multisite, skip emails not in local blog
	if(strpos($row->code,'Suppression'))
		$row->code .= ' (Postmark unsubscribe)';
	$date = (strpos($row->timestamp,'00-')) ? '' : date('F j, Y',strtotime($row->timestamp));
	
	// Get type-specific unsubscribes for this email
	$type_unsubscribes = rsvpmail_get_type_unsubscribes($row->email);
	$types_col = !empty($type_unsubscribes) ? esc_html(implode(', ', $type_unsubscribes)) : '-';
	
	if($row->code == 'bypass')
	printf('<tr><td></td><td>%s</td><td>%s %s</td><td>%s</td></tr>', esc_html($row->email),'bypass - protected', esc_html($date), $types_col);	
	else
	printf('<tr><td><input type="checkbox" name="remove[]" value="%s" /></td><td>%s</td><td>%s %s</td><td>%s</td></tr>',esc_attr($row->email), esc_html($row->email), esc_html($row->code), esc_html($date), $types_col);	
}
echo '</table><p><button>Update</button></p>';
}
echo '</form>';
}

function RSVPMaker_chimpshort($atts, $content = NULL ) {

$atts = shortcode_atts( array(
  'query' => 'post_type=post&posts_per_page=5',
  'format' => '',
  ), $atts );

	ob_start();
	query_posts($atts["query"]);

if ( have_posts() ) {
while ( have_posts() ) : the_post(); ?>
<div id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
<h3 class="entry-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
<?php
if(isset($atts["format"]) && ($atts["format"] == 'excerpt'))
	{
; ?>
<div class="excerpt-content">

<?php the_excerpt(); ?>

</div><!-- .excerpt-content -->
<?php	
	}
elseif(isset($atts["format"]) && ($atts["format"] == 'full'))
	{
; ?>
<div class="entry-content">

<?php the_content(); ?>

</div><!-- .entry-content -->
<?php
}
?>
</div>
<?php 
endwhile;
wp_reset_query();
} 

	$content = ob_get_clean();

	return $content;
}

function rsvpmaker_choice_to_email_content($choice) {
	$content = '';
		if('upcoming' == $choice) {
			$number_of_events = isset($_REQUEST['number_of_events']) ? intval($_REQUEST['number_of_events']) : 20;
			$content .= '<!-- wp:query {"queryId":0,"query":{"perPage":'.$number_of_events.',"pages":0,"offset":0,"postType":"rsvpmaker","order":"asc","author":"","search":"","exclude":[],"sticky":"","inherit":false,"eventOrder":"future","excludeType":0,"rsvp_only":false,"excludeCurrent":null},"namespace":"rsvpmaker/rsvpmaker-loop"} -->
<div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":1}} -->
<!-- wp:post-title {"isLink":true} /-->

<!-- wp:post-featured-image /-->

<!-- wp:rsvpmaker/rsvpdateblock /-->

<!-- wp:rsvpmaker/excerpt /-->

<!-- wp:read-more {"content":"Read More","style":{"spacing":{"padding":{"bottom":"var:preset|spacing|10"}}}} /-->

<!-- wp:rsvpmaker/button -->
<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"textColor":"base","style":{"color":{"background":"#f71b1b"},"className":"rsvplink","elements":{"link":{"color":{"text":"var:preset|color|base"}}},"border":{"radius":{"topLeft":"10px","topRight":"10px","bottomLeft":"10px","bottomRight":"10px"}}}} -->
<div class="wp-block-button"><a class="wp-block-button__link has-base-color has-text-color has-background has-link-color wp-element-button" href="#rsvpnow" style="border-top-left-radius:10px;border-top-right-radius:10px;border-bottom-left-radius:10px;border-bottom-right-radius:10px;background-color:#f71b1b">RSVP Now!</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
<!-- /wp:rsvpmaker/button -->
<!-- /wp:post-template --></div>
<!-- /wp:query -->'."\n\n";
		} 
		elseif('posts3' == $choice) {
			$posts = get_posts(3);
			foreach($posts as $post) {
				$content .= rsvpmail_post_format($post)."\n\n";
			}
		} 
		elseif('posts5' == $choice) {
			$posts = get_posts(5);
			foreach($posts as $post) {
				$content .= rsvpmail_post_format($post)."\n\n";
			}
		} 
		elseif('posts10' == $choice) {
			$posts = get_posts(10);
			foreach($posts as $post) {
				$content .= rsvpmail_post_format($post)."\n\n";
			}
		} 
		elseif('headlines10' == $choice) {
			$posts = get_posts(10);
			$content .= '<!-- wp:group {"layout":{"type":"constrained"}} -->
			<div class="wp-block-group"><!-- wp:heading -->
			<h2 class="wp-block-heading">From the Blog</h2>
			<!-- /wp:heading -->'."\n\n";
			foreach($posts as $post) {
				$content .= "<!-- wp:paragraph -->\n<p><a href=".'"'.get_permalink($post->ID).'">'. esc_html($post->post_title)."</a></p>\n<!-- /wp:paragraph -->\n\n";
			}
			$content .= '</div>
			<!-- /wp:group -->'."\n\n";
		} 
		else
		{
			$post = get_post(intval($choice));
			$log .= sprintf('<pre>Post: %s</pre>',htmlentities(var_export($post,true)));
			if($post) {
				$content .= rsvpmail_post_format($post)."\n\n";
				$log .= $content;
				//wp_die($log);
				$newsletter_title = $post->post_title;
				if('rsvpmaker' == $post->post_type) {
					$event = get_rsvpmaker_event($post->ID);
					$newsletter_title .= ' '.rsvpmaker_date(str_replace(', Y','',$rsvp_options['long_date']),$event->ts_start);
				}
		}
	}
	return array('content' => $content,'title' => $newsletter_title);
}

function rsvpmaker_email_get_content () {
global $wpdb, $current_user, $rsvp_options;
rsvpmaker_admin_heading('Content for Email',__FUNCTION__); 

if(isset($_REQUEST['newsletter_choice'])) {
	$newsletter_title = $content = '';
	$log = '';
	if(!empty($_REQUEST['newsletter_title']))
		$newsletter_title = sanitize_text_field(stripslashes($_REQUEST['newsletter_title']));
	foreach($_REQUEST['newsletter_choice'] as $choice) {
		if(empty($choice))
			continue;
		$content_title = rsvpmaker_choice_to_email_content($choice);
		$content .= $content_title['content'];
		if(empty($newsletter_title))
			$newsletter_title = $content_title['title'];
		$log .= sprintf('<p>%s</p>',  esc_html( $choice ) );
	}
	if(!empty($content)) {
		$content = '<!-- wp:paragraph {"placeholder":"Add email content here"} -->'."\n<p></p>\n<!-- /wp:paragraph -->\n\n".$content;
		$content = rsvpmailer_default_block_template_wrapper($content);
				// clean up gutenberg code
		$parsed_blocks = parse_blocks($content);
		$content = serialize_blocks($parsed_blocks);

		$newpost['post_title'] = $newsletter_title;
		$newpost['post_content'] = $content;
		$newpost['post_author'] = $current_user->ID;
		$newpost['post_type'] = 'rsvpemail';
		$newpost['post_status'] = 'publish';
		$post_id = wp_insert_post($newpost);
		if($post_id)
			printf('<div class="notice notice-success is-dismissible"><p>Newsletter created: %s <a href="%s">Edit</a> | <a href="%s">View</a></p></div>', esc_html($newpost['post_title']),esc_url(admin_url('post.php?action=edit&post='.$post_id)),esc_url(get_permalink($post_id)));
	}
}

$candidates = rsvpmail_candidate_templates();
$options = '';
foreach($candidates as $candidate) {
	$options .= sprintf('<option value="%d">%s %s</option>', esc_attr( $candidate->ID ),  esc_html( $candidate->post_title ),  esc_html( $candidate->post_modified ) );
}
$candidates = rsvpmail_candidate_templates(true);
$alt = '';
foreach($candidates as $candidate) {
	$alt .= sprintf('<option value="%d">%s %s</option>', esc_attr( $candidate->ID ),  esc_html( $candidate->post_title ),  esc_html( $candidate->post_modified ) );
}

$options = '<optgroup label="Templates">'.$alt.'</optgroup><optgroup label="Previous Emails">'.$options.'</optgroup>';

$event_options = '<option value="upcoming">'. esc_html__( 'Upcoming Events','rsvpmaker').'</option>';
$posts = '';
$future = rsvpmaker_get_future_events();
if(is_array($future))
foreach($future as $event)
	{
	$event_options .= sprintf('<option value="%s">%s - %s</option>' . "\n", esc_attr( $event->ID ),  esc_html( $event->post_title ),  esc_html( date( 'F j, Y', $event->ts_start ) ) );
	}
$event_options = '<optgroup label="Events">'.$event_options.'</optgroup>';

$sql = "SELECT ID, post_title FROM $wpdb->posts WHERE post_status='publish' AND post_type='post' ORDER BY post_date DESC LIMIT 0, 10";
$wpdb->show_errors();
$results = $wpdb->get_results($sql, ARRAY_A);
if($results)
{
foreach ($results as $row)
	{
	$posts .= sprintf( "<option value=\"%d\">%s</option>\n", esc_attr( $row["ID"] ),  esc_html( substr( $row["post_title"], 0, 80 ) ) );
	}
$postlists = '<option value="headlines10">'. esc_html__( '10 Latest Blog Headline Links','rsvpmaker').'</option><option value="posts10">'. esc_html__( '10 Latest Blog Posts','rsvpmaker').'</option><option value="posts5">'. esc_html__( '5 Latest Blog Posts','rsvpmaker').'</option><option value="posts3">'. esc_html__( '3 Latest Blog Posts','rsvpmaker').'</option>';
$posts = '<optgroup label="'. esc_html__( 'Recent Posts','rsvpmaker').'">'.$postlists.$posts."</optgroup>\n";
}

$other = $wpdb->get_results("SELECT * FROM $wpdb->posts WHERE post_status='publish' AND post_type != 'post' AND post_type != 'rsvpmaker' AND post_type != 'rsvpmaker_template' AND post_type != 'rsvpmaker_form' AND post_type != 'rsvpemail'  AND post_type != 'attachment'  AND post_type != 'wp_navigation' AND post_type != 'wp_template' AND post_type != 'wp_template_part' ORDER BY post_modified DESC LIMIT 0,30");
$oopt = '';
foreach($other as $row)
	$oopt .= sprintf( "<option value=\"%d\">%s (%s)</option>\n", esc_attr( $row->ID ),  esc_html( substr( $row->post_title, 0, 80 ) ),  esc_html( $row->post_type ) );
$oopt = '<optgroup label="'. esc_html__( 'Other Content','rsvpmaker').'">'.$oopt."</optgroup>\n";

$po = '';
$pages = get_pages();
foreach($pages as $page)
	$po .= sprintf( "<option value=\"%d\">%s</option>\n", esc_attr( $page->ID ),  esc_html( substr( $page->post_title, 0, 80 ) ) );
?>

<form action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=email_get_content') ); ?>" method="post" style="padding: 5px; background-color:#fff;">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); 
?>
<h2><?php  esc_html_e('Newsletter Builder','rsvpmaker');?></h2>
<p><input type="text" name="newsletter_title" placeholder="<?php esc_attr(esc_html_e( 'Newsletter Title','rsvpmaker')); ?>">
<em><?php  esc_html_e('Leave blank to use the title of the first selected post or event.','rsvpmaker');?></em></p>
<p>Choose multiple blog posts or events to include as starting points for your newsletter.</p>
<p><select name="newsletter_choice[]"><?php echo wp_kses($posts. $event_options. $oopt, dcarr_kses_form()); ?></select>
<p><select name="newsletter_choice[]"><option value=""></option><?php echo wp_kses($posts. $event_options. $oopt, dcarr_kses_form()); ?></select>
<div id="addhere"><a href="#" id="addchoice">+ More choices</a></div>
<p><input type="checkbox" name="excerpt" value="1" checked="checked"> <strong>Use Excerpt</strong> Blog posts should include a Read More link* </p>
<p><strong>Number of Events</strong> for upcoming events listing <input type="number" name="number_of_events" value="20" min="1"></p>
<p><button><?php  esc_html_e('Create Newsletter','rsvpmaker');?></button></p>
</form>	
<p><em>* For better control over what content will be chosen for the excerpt, use the <a target="_blank" href="https://rsvpmaker.com/knowledge-base/how-to-import-blog-and-event-content-into-invitation-emails-and-email-newsletters/#moreblock">More block</a> in the body of the blog post.</em></p>
<script>
	var choice = document.getElementById('emptychoice').innerHTML;
	var el = document.getElementById('addchoice');
var addChoice = function () {
	let addhere = document.getElementById('addhere');
	addhere.innerHTML = choice + choice + choice + choice +choice;
}

el.addEventListener('click', addChoice);
</script>
<?php
echo '<h2>'. esc_html('Create Based on Template or Previous Message','rsvpmaker').'</h2>';

printf('<form id="alt_template" name="alt_template" method="get" action="%s"><input type="hidden" name="post_type" value="rsvpemail"><select name="template">%s</select></p><p><button>%s</button></p></form>',esc_url(admin_url('post-new.php')),wp_kses($options, dcarr_kses_form()), esc_html__( 'Load Content','rsvpmaker'));
?>
<form action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail') ); ?>" method="get">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
<h2><?php  esc_html_e('Email Based on Event','rsvpmaker');?></h2><p><select name="rsvpevent_to_email"><?php echo wp_kses($event_options, dcarr_kses_form()); ?></select>
</select>
</p>
<button><?php  esc_html_e('Load Content','rsvpmaker');?></button>
</form>	
<form action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail') ); ?>" method="get">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
<h2><?php  esc_html_e('Email Based on Post','rsvpmaker');?></h2><p><select name="post_to_email"><?php echo wp_kses($posts, dcarr_kses_form()); ?></select>
</select>
<br /><input type="radio" name="excerpt" value="0" checked="checked"> <?php  esc_html_e('Full text','rsvpmaker');?> <input type="radio" name="excerpt" value="1"> <?php  esc_html_e('Excerpt','rsvpmaker');?>
</p>
<button><?php  esc_html_e('Load Content','rsvpmaker');?></button>
</form>	
<h2><?php  esc_html_e('Email Based on Page','rsvpmaker');?></h2>
<p><select name="post_to_email"><?php echo wp_kses($po, dcarr_kses_form()); ?></select>
</select>
<br /><input type="radio" name="excerpt" value="0" checked="checked"> <?php  esc_html_e('Full text','rsvpmaker');?> <input type="radio" name="excerpt" value="1"> <?php  esc_html_e('Excerpt','rsvpmaker');?>
</p>
<button><?php  esc_html_e('Load Content','rsvpmaker');?></button>
</form>	

<?php

} // end chimp get content

function rsvpmaker_email_list_okay ($rsvp) {
		$mergevars["FNAME"] = stripslashes($rsvp["first"]);
		$mergevars["LNAME"] = stripslashes($rsvp["last"]);
		RSVPMaker_Chimp_Add($rsvp["email"],$mergevars);
		rsvpmaker_mailpoet_email_list_okay($rsvp);
		rsvpmaker_guest_list_add($rsvp['email'],$rsvp['first'],$rsvp['last'],'rsvp_form_signup',0);
}

function get_rsvpmaker_email_template() {
global $rsvpmail_templates;
//$templates = get_option('rsvpmaker_email_template');

$templates[0]['slug'] = 'default';
$templates[0]['html'] = '<html>
<head>
<title>*|MC:SUBJECT|*</title>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<style>
#background {background-color: #FFFFFF; padding: 10px; margin-top: 0; max-width: 800px;}
#content {padding: 5px; background-color: #FFFFFF; margin-left: auto; margin-right: auto; margin-top: 10px; margin-bottom: 10px; padding-bottom: 50px;}
</style>
</head>
<body>
<div style="display: none">[rsvpmailer_preview]</div>
<div id="background">
<div id="content">

<div style="font-size: small; border: thin dotted #999;">Email not displaying correctly? <a href="*|ARCHIVE|*" class="adminText">View it in your browser.</a></div>

[rsvpmaker_email_content]

</div><!-- end content area -->
</div><!-- end background -->

<div id="messagefooter">
*|LIST:DESCRIPTION|*<br>
<br>
<a href="*|UNSUB|*">Unsubscribe</a> *|EMAIL|* from this list | <a href="*|FORWARD|*">Forward to a friend</a> | <a href="*|UPDATE_PROFILE|*">Update your profile</a>
<br>
*|LIST:COMPANY|*<br>
*|LIST:ADDRESS|*<br>
<em>Copyright (C) *|CURRENT_YEAR|* *|LIST:COMPANY|* All rights reserved.</em><br>    
*|REWARDS|*</div>
</body>
</html>';
$templates[1]['slug'] = 'transactional';
$templates[1]['html'] = '<html>
<head>
<title>*|MC:SUBJECT|*</title>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
</head>
<body>
<div style="display: none">[rsvpmailer_preview]</div>
<div id="tx-background">
<div id="tx-content">

[rsvpmaker_email_content]

<div id="messagefooter">
*|LIST:DESCRIPTION|*<br>
<br>
<a href="*|UNSUB|*">Unsubscribe</a> *|EMAIL|* from this list | <a href="*|FORWARD|*">Forward to a friend</a> | <a href="*|UPDATE_PROFILE|*">Update your profile</a>
<br>
*|LIST:COMPANY|*<br>
*|LIST:ADDRESS|*<br>
<em>Copyright (C) *|CURRENT_YEAR|* *|LIST:COMPANY|* All rights reserved.</em><br>    
*|REWARDS|*</div>

</div><!-- end content area -->
</div><!-- end background -->
</body>
</html>';

$styles = rsvpmaker_included_styles();
foreach($templates as $index => $template)
{
	$html = $template['html'];
	$html = rsvpmaker_add_style_to_email_html($html);
	$templates[$index]['html'] = $html;
}
$rsvpmail_templates = $templates;	
return $templates;
}

function rsvpmaker_add_style_to_email_html($html) {
	$styles = rsvpmaker_included_styles();
	if(strpos($html,'<style'))
		$html = preg_replace('/<styl.+>/','<style type="text/css">'."\n".$styles."\n",$html);
	else
		$html = str_replace('</head>',"<style>\n".$styles."\n</style></head>",$html);
	return $html;
}

function rsvpmaker_tx_email($event_post, $mail) {

//used with rsvpmaker_email_content shortcode in template
global $rsvpmaker_tx_content;
global $rsvpmaker_message_type;

// Set message type from mail array if provided
if (!empty($mail["message_type"])) {
	$rsvpmaker_message_type = $mail["message_type"];
}

$rsvpmaker_tx_content = rsvpmailer_default_block_template_wrapper($mail["html"],true);
$mail["html"] = rsvpmail_filter_style($rsvpmaker_tx_content);
$title = ($event_post) ? $event_post->post_title : 'misc transaction';
$rsvpfooter_text = '

==============================================
*|LIST:DESCRIPTION|*

Unsubscribe *|EMAIL|* from this list:
*|UNSUB|*
';

$mail["html"] = rsvpmaker_email_html($mail['html']);
$mail['text'] = rsvpmaker_text_version($mail["html"], $rsvpfooter_text);

$problem = rsvpmail_is_problem($mail["to"], $rsvpmaker_message_type);
	if($problem)
		{
			// error_log('rsvpmailer blocked sending to email: '.$problem.' '.var_export($mail,true));
			return;
		}
	$result = rsvpmailer($mail, esc_html__( '<div class="rsvpexplain">This message was sent to you as a follow up to your registration for','rsvpmaker').' '.$title.'</div>' );
	// error_log('2993 rsvpmailer sending to '.$mail["to"].' subject: '.$mail["subject"].' '.var_export($mail,true).' '.$result);
}

function rsvpmaker_email_content ($atts, $content) {
global $wp_filter;
global $post;
global $templatefooter;
$templatefooter = isset($atts["templatefooter"]);
global $rsvpmaker_tx_content;
if(!empty($rsvpmaker_tx_content))
	return $rsvpmaker_tx_content;
if(function_exists('bp_set_theme_compat_active'))
bp_set_theme_compat_active( false );//stop buddypress from causing trouble

ob_start();
$corefilters = array('convert_chars','wpautop','wptexturize','event_content');
foreach($wp_filter["the_content"] as $priority => $filters)
	foreach($filters as $name => $details)
		{
		//keep only core text processing or shortcode
		if(!in_array($name,$corefilters) && !strpos($name,'hortcode'))
			{
			if(isset($_GET["debug"]))
				echo '<br />Remove '. esc_html($name).' '. esc_html($priority);
			$r = remove_filter( 'the_content', $name, $priority );
			}
		}
if(isset($_GET["debug"])) {
	echo '<pre>';
	//print_r($wp_filter);
	echo '</pre>';
}

global $rsvp_options;

?>
<!-- editors note goes here -->
<div id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
<?php if(get_post_meta($post->ID,"_email_headline",true)) { ; ?>
<h1 class="entry-title"><?php the_title(); ?></h1>
<?php } ; ?>
<div class="entry-content">
<?php echo wp_kses_post($post->post_content); ?>
</div><!-- .entry-content -->
</div><!-- #post-## -->
<div class="footer"><!-- footer --></div>
<?php 
$content = ob_get_clean();
$content = rsvpmaker_email_html($content);
return $content;
}

function rsvpmaker_mailchimp_list_dropdown($apikey, $chosen = '') {
if(empty($apikey))
	return '<option value="">none</option>';
try {
    $MailChimp = new MailChimpRSVP($apikey);
} catch (Exception $e) {
    return '<option value="">none '.$e->getMessage().'</option>';
}

$retval = $MailChimp->get('lists');

$options = '';
if (is_array($retval)){
	foreach ($retval["lists"] as $list){
		$s = ($chosen == $list['id']) ? ' selected="selected" ' : '';
		$options .=  '<option value= "'.esc_attr($list['id']).'"'. " $s >". esc_html($list['name']).'</option>';
	}
}
return $options;
}

function rsvpmaker_mailchimp_list_array($apikey) {
	if(empty($apikey))
		return [];
	try {
		$MailChimp = new MailChimpRSVP($apikey);
	} catch (Exception $e) {
		return [
			['value'=>'','label'=>'none '.$e->getMessage()]
		];
	}

	$retval = $MailChimp->get('lists');

	$options = [['value'=>'','label'=>'None']];
	if (is_array($retval)){
		foreach ($retval["lists"] as $list){
			$options[] = array('value'=>$list['id'],'label'=>$list['name']);
		}
	}
	return $options;
}

function rsvpmaker_event_to_embed($post_id, $event_post = NULL, $context = '') {
		global $email_context;
		global $rsvp_options;
		global $post;
		$backup = $post;
		$email_context = true;
		if(empty($event_post))
			$event_post = get_post($post_id);
		$event_embed["subject"] = $event_post->post_title;
		$event_embed["content"] = sprintf('<!-- wp:heading -->
<h2 class="wp-block-heading"><a href="%s">%s</a></h2>
<!-- /wp:heading -->'."\n",get_permalink($post_id),apply_filters('the_title',$event_post->post_title));
		if($event_post->post_type == 'rsvpmaker')
		{
		$date_array = rsvp_date_block($post_id);
		$dateblock = trim(strip_tags($date_array["dateblock"]));
		$dur = $date_array["dur"];
		$last_time = $date_array["last_time"];
		$tmlogin = (strpos($event_post->post_content,'[toastmaster')) ? sprintf('<!-- wp:paragraph -->
<p><a href="%s">Login</a> to sign up for roles</p>
<!-- /wp:paragraph -->',wp_login_url( get_post_permalink( $post_id ) ) ) : '';
		$event_embed["content"] .= sprintf('<!-- wp:paragraph -->
<p><strong>%s</strong></p>
<!-- /wp:paragraph -->',$dateblock).$tmlogin;			
		}
		$event_embed["content"] .= rsvpmaker_email_html($event_post->post_content);
		if(get_post_meta($post_id,'_rsvp_on',true))
		{
		if(get_post_meta($post_id,'_rsvp_count',true))
			$event_embed["content"] .= rsvpcount($post_id);
		if($context != 'confirmation')
			{ // add the rsvp button / link except in confirmation messages that include Update RSVP version
				$rsvplink = get_rsvp_link($post_id);
				$event_embed["content"] .= "<!-- wp:paragraph -->\n".$rsvplink."\n<!-- /wp:paragraph -->";		
			}
		}
		$post = $backup;
		if(function_exists('do_blocks')){
			$event_embed["content"] = rsvpmaker_email_html($event_embed["content"]);			
		}
		else 
		$event_embed["content"] = wpautop($event_embed["content"]);
		$post = $backup;
		return $event_embed;
}

function rsvpmaker_upcoming_email($atts) {
	$output = '';
	$weeks = (empty($atts["weeks"])) ? 4 : $atts["weeks"];
	$end = date('Y-m-d',rsvpmaker_strtotime('+'.$weeks.' weeks')). ' 23:59:59';
	$upcoming = rsvpmaker_get_future_events(' a1.meta_value < "'.$end.'"');
	if(is_array($upcoming))
	foreach($upcoming as $embed)
		{
		$event = rsvpmaker_event_to_embed($embed->ID,$embed);
		$output .= $event["content"]."\n\n";
		}
	if(isset($atts["looking_ahead"]))
		{
			$weeksmore = $atts["looking_ahead"];
			$label = (empty($atts["looking_ahead_label"])) ? '<h2>Looking Ahead</h2>' : '<h2 class="looking_ahead">'.$atts["looking_ahead_label"].'</h2>';
			$extra = date('Y-m-d',rsvpmaker_strtotime($end .' +'.$weeksmore.' weeks')). ' 23:59:59';
			$upcoming = rsvpmaker_get_future_events(' a1.meta_value > "'.$end .'" AND  a1.meta_value < "'.$extra.'"');
			if(is_array($upcoming))
				{
					$output .= $label."\n";
					foreach($upcoming as $ahead)
						$output .= sprintf('<p><a href="%s">%s - %s</a></p>', esc_url( get_permalink( $ahead->ID ) ),  esc_html( $ahead->post_title ),  esc_html( date( 'F j', rsvpmaker_strtotime( $ahead->datetime ) ) ) );
				}
		}	
	return $output;
}

function rsvpmaker_is_email_context () {
	global $email_context;
	return (isset($email_context) && $email_context);
}

function rsvpmaker_cron_email_send($post_id,$user_id,$posthash = '') {
	global $rsvpmaker_cron_context;
	$rsvpmaker_cron_context = 2; // 1 means preview
	rsvpmailer_delayed_send($post_id,$user_id,$posthash);
}

function rsvpmaker_cron_email_preview($post_id, $user_id, $posthash) {
global $rsvpmaker_cron_context;
global $wp_query;
$rsvpmaker_cron_context = 1; // 1 means preview
rsvpmailer_delayed_send($post_id,$user_id,$posthash);
}

function rsvpmaker_cron_email_preview_now() {
	if(isset($_GET['cronemailpreview']))
	{
		$args = explode('-',sanitize_text_field($_GET['cronemailpreview']));
		rsvpmaker_cron_email_preview($args[0],$args[1],$args[2]);
	}
}

add_filter( 'post_row_actions', 'rsvpmaker_row_actions', 10, 2 );
function rsvpmaker_row_actions( $actions, WP_Post $post ) {
	global $current_user;
    if ($post->post_type == 'rsvpemail') {
        return $actions;
    }
	if($post->post_type == 'rsvpmaker_template') {
		$actions['rsvpmaker_options'] = sprintf('<a href="%s">%s</a>', esc_url( admin_url('edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t='). $post->ID ),  esc_html__( 'Create / Update','rsvpmaker'));
	}

	if(current_user_can('edit_post',$post->ID))
	{
		if($post->post_type == 'rsvpmaker') {
			$actions['rsvpmaker_invite2'] = sprintf('<a href="%s">%s</a>', esc_url( admin_url('edit.php?post_type=rsvpemail&rsvpevent_to_email='). $post->ID ),  esc_html__( 'Embed in RSVP Email','rsvpmaker'));	
		}
		$actions['rsvpmaker_invite'] = sprintf('<a href="%s">%s</a>', esc_url( admin_url('edit.php?post_type=rsvpemail&post_to_email='). $post->ID ),  esc_html__( 'Copy to RSVP Email','rsvpmaker'));
		if($post->post_type != 'rsvpmaker') {
			$actions['excerpt_to_email'] = sprintf('<a href="%s">%s</a>', esc_url( admin_url('edit.php?post_type=rsvpemail&excerpt=1&post_to_email='). $post->ID ),  esc_html__( 'Excerpt to RSVP Email','rsvpmaker'));
		}
		if($post->post_type == 'rsvpmaker') {
			$actions['switch_template'] = sprintf('<a href="%s">%s</a>', esc_url( admin_url('edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&apply_target='). $post->ID . '#applytemplate' ),  esc_html__( 'Switch Template','rsvpmaker'));
			$template_id = get_post_meta( $post->ID, '_meet_recur', true );
			if($template_id)
				$actions['no_meeting'] = sprintf('<a href="%s">%s</a>', esc_url( admin_url('edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t='). $template_id .'&nomeeting='. $post->ID .'#no-meeting-form' ),  esc_html__( 'No meeting (exception to schedule)','rsvpmaker'));
		}
		if(($post->post_type == 'rsvpmaker') || ($post->post_type == 'rsvpmaker_template'))
			$actions['copy_to_template'] = sprintf('<a href="%s">%s</a>',esc_url(admin_url('?copy_to_rsvp_template=').$post->ID), esc_html__( 'Copy to New Template','rsvpmaker'));
	}
	else {
	if($post->post_type == 'rsvpmaker')
	{
		$eds = rsvpmaker_get_additional_editors($post->ID);
		if(!empty($eds) && in_array($current_user->ID,$eds))
			$actions['edit_override'] = sprintf('<a href="%s">%s</a>',esc_url(admin_url('post.php?action=edit&post=').$post->ID), esc_html__( 'Edit','rsvpmaker'));
	}
	}
return $actions;
}

//based on Austin Matzko's code from wp-hackers email list
function rsvpmaker_filter_where_recent($where = '') {
global $blog_weeks_ago;

if(0 == (int) $blog_weeks_ago)
	$blog_weeks_ago = 1;
	$week_ago_stamp = rsvpmaker_strtotime('-'.$blog_weeks_ago.' week');
	$week_ago = date('Y-m-d H:i:s',$week_ago_stamp);
    $where .= " AND post_date > '" . $week_ago . "'";
    return $where;
}

function get_rsvp_notekey($epost_id = 0) {
	global $post, $rsvpmaker_cron_context;
	if(!$epost_id && isset($post->ID))
		$epost_id = $post->ID;

	if(!empty($rsvpmaker_cron_context) && $rsvpmaker_cron_context == 2)
	{
		$notekey = 'editnote'.rsvpmaker_date('Y-m-d',time()); // live not preview broadcast or editing
	}
	else {
		$stamp = rsvpmaker_next_scheduled($epost_id, true);
		if(empty($stamp))
			return 'nonesuch';
		//wp_die($stamp);
		//$stamp = preg_replace('/M [a-z]+$/','M',$stamp);
		$notekey = 'editnote'.rsvpmaker_date('Y-m-d',$stamp);//date('YmdH',rsvpmaker_strtotime($stamp));
	}
	return $notekey;
}

function rsvpmaker_recent_blog_posts ($atts) {
global $wp_query;
global $post;
$backup = $wp_query;
$was = $post;
global $blog_weeks_ago;
$blog_weeks_ago = (!empty($atts["weeks"])) ? $atts["weeks"] : 1;

$ts = rsvpmaker_next_scheduled($post->ID);
$cron = get_post_meta($post->ID,'rsvpmaker_cron_email',true);
$notekey = get_rsvp_notekey();
$chosen = (int) get_post_meta($post->ID,$notekey,true);

add_filter('posts_where', 'rsvpmaker_filter_where_recent');
query_posts('post_type=post');
if (have_posts()) :
while (have_posts()) : the_post(); 
if($post->ID == $chosen)
	{
	continue;
	}
if($post->comment_count)
	$c = sprintf(" (%d comments)",$post->comment_count);
else
	$c = "";
$output .= '<h4><a href="'. get_permalink() .'" rel="bookmark">'. get_the_title() .'</a> By '. get_the_author() . $c . "</h4>\n<p>".get_the_excerpt()."</p>\n";
 endwhile;
endif;
remove_filter('posts_where', 'rsvpmaker_filter_where_recent');
if(!empty($output))
	$output = '<h3>'. esc_html__( 'From the Blog','rsvpmaker')."</h3>\n".$output;
$wp_query = $backup;
$post = $was;
return $output;
}

function rsvpmaker_cron_active ($cron_active,$cron){
if(empty($cron["cron_condition"]) || ($cron["cron_condition"] == 'none'))
	return $cron_active;
if(! $cron_active)
	return $cron_active;
if($cron["cron_condition"] == 'events')
	{
	if(!empty($_GET["cron_filter_debug"]))
	echo "<p>test:". esc_html($cron["cron_condition"])."</p>";
	return rsvpmaker_count_future_events();
	}
elseif($cron["cron_condition"] == 'posts')
	{
	if(!empty($_GET["cron_filter_debug"]))
	echo "<p>test:". esc_html($cron["cron_condition"])."</p>";
	return rsvpmaker_count_recent_posts();
	}
elseif($cron["cron_condition"] == 'and')
	{
	if(!empty($_GET["cron_filter_debug"]))
	echo "<p>test:". esc_html($cron["cron_condition"])."</p>";
	return (rsvpmaker_count_recent_posts() && rsvpmaker_count_future_events()) ? 1 : 0;
	}
elseif($cron["cron_condition"] == 'or')
	{
	if(!empty($_GET["cron_filter_debug"]))
	echo "<p>test:". esc_html($cron["cron_condition"])."</p>";
	return (rsvpmaker_count_recent_posts() || rsvpmaker_count_future_events()) ? 1 : 0;
	}
return $cron_active;
}
add_filter('rsvpmaker_cron_active','rsvpmaker_cron_active',5,2);

function rsvpmail_unsubscribe () {
if(!isset($_REQUEST['rsvpmail_unsubscribe']))
	return;
//if they unsubscribed, don't pester them
setcookie('rsvpmail_subscriber',1,time()+YEAR_IN_SECONDS);
global $wpdb;

// Get message_type if provided
$message_type = !empty($_REQUEST['message_type']) ? sanitize_text_field($_REQUEST['message_type']) : '';

?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title><?php bloginfo( 'name' ); echo ' - '. esc_html__( 'Email Unsubscribe'); ?></title>
<style>
body {background-color: #000;}
#main {background-color: #FFF; max-width: 600px; margin-left: auto; margin-right: auto; margin-top: 25px; padding: 25px;}
h1 {font-size: 20px;}
.section {margin-top: 20px; padding: 15px; border: 1px solid #ccc; border-radius: 5px;}
.unsub-option {margin: 10px 0;}
</style>
</head>
<body>
<div id="main">
<h1><?php bloginfo( 'name' ); echo ' - '. esc_html__( 'Email Unsubscribe'); ?></h1>
<?php

// Handle form submissions
if(isset($_POST['unsubscribe_action']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
{
	$e = sanitize_text_field(strtolower(trim($_POST['rsvpmail_unsubscribe'])));
	$action = sanitize_text_field($_POST['unsubscribe_action']);
	
	if(!rsvpmail_contains_email($e))
		echo 'Error: invalid email address';
	else
	{
		if($action === 'type' && !empty($_POST['message_type'])) {
			// Unsubscribe from specific message type
			$msg_type = sanitize_text_field($_POST['message_type']);
			rsvpmail_add_type_unsubscribe($e, $msg_type);
			echo '<p>'. esc_html__( 'Unsubscribed','rsvpmaker').' <strong>'. esc_html($e).'</strong> '. esc_html__( 'from','rsvpmaker').' <strong>'. esc_html($msg_type).'</strong>.</p>';
			$msg = sprintf('RSVPMaker unsubscribe: %s from message type: %s', $e, $msg_type);
		}
		else if($action === 'all') {
			// Unsubscribe from all messages
			rsvpmail_add_problem($e,'unsubscribed');
			echo '<p>'. esc_html__( 'Unsubscribed','rsvpmaker').'<strong> '. esc_html($e).'</strong> '. esc_html__( 'from website email lists','rsvpmaker').'</p>';
			$msg = 'RSVPMaker unsubscribe: '.$e;
			
			// Update MailChimp if connected
			$chimp_options = get_option('chimp', array());
			if(!empty($chimp_options) && !empty($chimp_options["chimp-key"]))
			{
				$apikey = $chimp_options["chimp-key"];
				$listId = $chimp_options["chimp-list"];
				$MailChimp = new MailChimpRSVP($apikey);
				$result = $MailChimp->patch("lists/$listId/members/".md5(strtolower($e)), array(
							'status' => 'unsubscribed'));
				if($MailChimp->success())
					{
					echo '<p>'. esc_html__( 'Unsubscribed from MailChimp email list','rsvpmaker').': '. esc_html($listId).'</p>';
					$msg .= "\n\nRemoved from MailChimp list";
					}
				else
					{
					echo '<p>'. esc_html__( 'Error attempting to unsubscribe from MailChimp email list','rsvpmaker').': '. esc_html($listId).'</p>';	
					$msg .= "\n\nMailChimp unsubscribe error";
					}
			}
		}

		wp_mail(get_option('admin_email'), $e.' '. esc_html__( 'unsubscribed','rsvpmaker').': '.get_option('blogname').' (RSVPMaker)',$msg);
		do_action('rsvpmail_unsubscribe',$e, !empty($msg_type) ? $msg_type : 'all');
	}
}

if(isset($_POST['change_to']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION )) {
	$to = sanitize_text_field($_POST['change_to']);
	$e = sanitize_text_field(strtolower(trim($_POST['rsvpmail_unsubscribe'])));
	if(is_email($to)) {
		$native = rsvpmaker_guest_list_lookup_by_email ($e);
		rsvpmaker_guest_list_add($to,$native->first_name,$native->last_name,$native->segment,0);
		printf('<p><strong>Important:</strong> Check your email for a message asking you to confirm the new address <strong>%s</strong></p>', esc_html($to));
	}
	else
		echo '<p>Error: new email is invalid</p>';
}

if(isset($_GET['rsvpmail_unsubscribe']))
{
$e = sanitize_text_field(trim($_GET['rsvpmail_unsubscribe']));
$message_type = !empty($_GET['message_type']) ? sanitize_text_field($_GET['message_type']) : '';

// Get human-readable message types
$message_types = rsvpmail_get_standard_message_types();
$message_type_label = !empty($message_type) && isset($message_types[$message_type]) ? $message_types[$message_type] : '';

?>

<?php if(!empty($message_type) && !empty($message_type_label)) { ?>
	<div class="section">
		<h2><?php esc_html_e('Unsubscribe Options', 'rsvpmaker'); ?></h2>
		<p><?php echo sprintf(esc_html__('You were sent an email about: %s', 'rsvpmaker'), esc_html($message_type_label)); ?></p>
		
		<form method="post" action="<?php echo esc_url( site_url() ); ?>">
			<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
			<input type="hidden" name="rsvpmail_unsubscribe" value="<?php echo esc_attr($e); ?>">
			
			<div class="unsub-option">
				<h3><?php esc_html_e('Option 1: Unsubscribe from this type of email only', 'rsvpmaker'); ?></h3>
				<p><?php echo sprintf(esc_html__('You will continue to receive other types of emails from %s', 'rsvpmaker'), esc_html(get_bloginfo('name'))); ?></p>
				<input type="hidden" name="unsubscribe_action" value="type">
				<input type="hidden" name="message_type" value="<?php echo esc_attr($message_type); ?>">
				<button><?php echo sprintf(esc_html__('Unsubscribe from %s only', 'rsvpmaker'), esc_html($message_type_label)); ?></button>
			</div>
		</form>
		
		<form method="post" action="<?php echo esc_url( site_url() ); ?>">
			<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
			<input type="hidden" name="rsvpmail_unsubscribe" value="<?php echo esc_attr($e); ?>">
			
			<div class="unsub-option">
				<h3><?php esc_html_e('Option 2: Unsubscribe from all emails', 'rsvpmaker'); ?></h3>
				<p><?php esc_html_e('You will no longer receive any emails from this site.', 'rsvpmaker'); ?></p>
				<input type="hidden" name="unsubscribe_action" value="all">
				<button><?php esc_html_e('Unsubscribe from all emails', 'rsvpmaker'); ?></button>
			</div>
		</form>
	</div>
<?php } else { ?>
	<!-- No message_type specified, show traditional form -->
	<form method="post" action="<?php echo esc_url( site_url() ); ?>">
		<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
		<input type="hidden" name="unsubscribe_action" value="all">
		<input type="email" name="rsvpmail_unsubscribe" value="<?php echo esc_attr($e); ?>" required>
		<button><?php  esc_html_e('Unsubscribe','rsvpmaker'); ?></button>
	</form>
<?php } ?>

<?php
$native = rsvpmaker_guest_list_lookup_by_email ($e);
if($native) {
?>
	<div class="section">
		<h3><?php esc_html_e('Or: Change Email', 'rsvpmaker'); ?></h3>
		<form method="post" action="<?php echo esc_url( site_url() ); ?>">
			<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
			<p><?php esc_html_e('Change From', 'rsvpmaker'); ?><br>
			<input type="email" name="rsvpmail_unsubscribe" value="<?php echo esc_attr($e); ?>">
			<p><?php esc_html_e('Change To', 'rsvpmaker'); ?><br>
			<input type="email" name="change_to">
			<button><?php  esc_html_e('Change Email','rsvpmaker'); ?></button>
		</form>
	</div>
<?php
}

}

printf('<p>%s <a href="%s">%s</a></p>', esc_html__( 'Continue to','rsvpmaker'),esc_url(site_url()), esc_html(site_url()));

?>
</div>
</body>
</html>
<?php
exit();
}

function rsvpmail_confirm_subscribe () {
	if(!isset($_REQUEST['rsvpmail_subscribe']))
		return;
	setcookie('rsvpmail_subscriber',1,time()+YEAR_IN_SECONDS);
	?>
	<!doctype html>
	<html>
	<head>
	<meta charset="utf-8">
	<title><?php bloginfo( 'name' ); echo ' - '. esc_html__( 'Email Confirm Subscription','rsvpmaker'); ?></title>
	<style>
	body {background-color: #000;}
	#main {background-color: #FFF; max-width: 600px; margin-left: auto; margin-right: auto; margin-top: 25px; padding: 25px;}
	h1 {font-size: 20px;}
	</style>
	</head>
	<body>
	<div id="main">
	<h1><?php bloginfo( 'name' ); echo ' - '. esc_html__( 'Confirm Email List Subscription','rsvpmaker'); ?></h1>
	<?php
	$e = sanitize_text_field(strtolower(trim($_REQUEST['rsvpmail_subscribe'])));
	if(!rsvpmail_contains_email($e))
		echo 'Error: invalid email address';
	else
		{
		rsvpmail_confirm_email($e);
		rsvpmail_remove_problem($e);
		echo wp_kses_post(rsvpmail_replace_email_placeholder(get_option('rsvpmailer_list_confirmation_message'), $e));
		rsvpmaker_guest_email_welcome($e);
		echo '<p>'. esc_html__( 'Confirmed subscription to website email list for ','rsvpmaker'). esc_html($e).'</p>';
		do_action('rsvpmail_subscribe',$e);
		}

	printf('<p>%s <a href="%s">%s</a></p>', esc_html__( 'Continue to','rsvpmaker'),esc_url(site_url()), esc_html(site_url()));

	?>
	</div>
	</body>
	</html>
	<?php
exit();
}

function rsvpmaker_notification_templates () {

rsvpmaker_admin_heading( esc_html__( 'Notification Templates','rsvpmaker'),__FUNCTION__);
echo '<p>'. esc_html__( 'Use this form to customize notification and confirmation messages and the information to be included in them. Template placeholders such as [rsvpdetails] are documented at the bottom of the page.').'</p>';

if ( isset( $_POST['ntemp'] ) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) ) {
	$output = '<h2>' .  esc_html__( 'Updated', 'rsvpmaker' ) . '</h2>';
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
	$output .= sprintf( '<p><a href="%s">%s</a></p>', esc_url(admin_url( 'edit.php?post_type=rsvpemail&page=rsvpmaker_notification_templates' )),  esc_html__( 'Edit', 'rsvpmaker' ) );
}

$sample_data = array('rsvpdetails' => "first: John\nlast: Smith\nemail:js@example.com",'rsvpyesno' =>  esc_html__( 'YES','rsvpmaker'), 'rsvptitle' => 'Special Event', 'rsvpdate' => 'January 1, 2020','rsvpmessage' => 'Thank you!', 'rsvpupdate' => '<p><a style="width: 8em; display: block; border: medium inset #FF0000; text-align: center; padding: 3px; background-color: #0000FF; color: #FFFFFF; font-weight: bolder; text-decoration: none;" class="rsvplink" href="%s">'.  esc_html__( 'RSVP Update','rsvpmaker').'</a></p>');
$sample_data = apply_filters('rsvpmaker_notification_sample_data',$sample_data);
$template_forms = get_rsvpmaker_notification_templates ();
printf('<form id="rsvpmaker_notification_templates" action="%s" method="post">',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_notification_templates')));
wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
foreach($template_forms as $slug => $form)
	{
	if(!is_array($form))
		continue;
	echo '<div style="border: thin dotted #555; margin-bottom: 5px;">';
	printf('<h2>%s</h2>', esc_html(ucfirst(str_replace('_',' ',$slug))));
	foreach($form as $field => $value)
		{
			printf('<div>%s</div>', esc_html(ucfirst(str_replace('_',' ',$field))));
			if($field == 'body')
				printf('<p><textarea name="ntemp[%s][%s]" style="width: 90; height: 100px;">%s</textarea></p>', esc_attr( $slug ), esc_attr( $field ), esc_textarea($value));
			elseif($field == 'sample_data')
				$sample_data = $value;
			else
				printf('<p><input type="text" name="ntemp[%s][%s]" value="%s" style ="width: 90%%" /></p>', esc_attr( $slug ), esc_attr( $field ), esc_attr($value));
		}
	if(isset($_GET[$slug]))
	{
	echo '<h3>Example</h3>';
	$example = '<p><strong>Subject: </strong>'.$form['subject']."</p>\n\n".$form['body'];
	foreach($sample_data as $field => $value)
		$example = str_replace('['.$field.']',$value,$example);

	$example = wpautop($example);
	echo wp_kses_post(rsvpmaker_email_html($example));
	}
	echo '</div>';//end border

	}
	printf('<h3>%s: <input type="text" name="newtemplate_label"></h3>', esc_html__( 'Custom Label','rsvpmaker-for-toastmasters'));
	echo '<p>Subject<br /><input type="text" name="newtemplate[subject]" value="" style ="width: 90%" /></p>';
	echo '<p>Body<br /><textarea name="newtemplate[body]" style="width: 90%; height: 100px;"></textarea></p>';

echo wp_kses( submit_button(), dcarr_kses_form() ).'</form>';

printf('<p><a href="%s">Reset to defaults</a></p>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_notification_templates&reset=1')));
echo   '<p>'.wp_kses_post(__("RSVPMaker template placeholders:<br />[rsvpyesno] YES/NO<br />[rsvptitle] event post title<br />[rsvpdate] event date<br />[datetime] event date and time<br />[rsvpmessage] the message you supplied when you created/edited the event (default is Thank you!)<br />[rsvpdetails] information supplied by attendee<br />[rsvpupdate] button users can click on to update their RSVP<br />[rsvpcount] number of people registered<br />[event_title_link] a link to the event, with the event title and date/time",'rsvpmaker')).'</p>';
echo '<p>[rsvpmessage] and [rsvpdetails] should only be used in a notification template. Other codes can be used in the body of a confirmation message or the subject line of a reminder.</p>';
do_action('rsvpmaker_notification_templates_doc');
rsvpmaker_admin_page_bottom($hook);
}

function get_rsvpmaker_notification_templates () {
global $email_context;
$email_context = true;
$templates = get_option('rsvpmaker_notification_templates', array());
//$template_forms represents the defaults
$template_forms['notification'] = array('subject' => 'RSVP [rsvpyesno] for [rsvptitle] on [rsvpdate]','body' => "Just signed up:\n\n<div class=\"rsvpdetails\">[rsvpdetails]</div>");
$template_forms['confirmation'] = array('subject' => 'Confirming RSVP [rsvpyesno] for [rsvptitle] on [rsvpdate]','body' => "<div class=\"rsvpmessage\">[rsvpmessage]</div>\n\n<div class=\"rsvpdetails\">[rsvpdetails]</div>");
$template_forms['confirmation_after_payment'] = array('subject' => 'Confirming payment for [rsvptitle] on [rsvpdate]','body' => "<div class=\"rsvpmessage\">[rsvpmessage]</div>\n\n<div class=\"rsvpdetails\">[rsvpdetails]</div>\n\nIf you wish to change your registration, you can do so using the button below. [rsvpupdate]");
$template_forms['receipt'] = array('subject' => 'Receipt for [rsvptitle] on [rsvpdate]','body' => "<div class=\"rsvpmessage\">[rsvpmessage]</div>");
$template_forms['payment_reminder'] = array('subject' => 'Payment Required: [rsvptitle] on [rsvpdate]','body' => "We received your registration, but it is not complete without a payment. Please follow the link below to complete your registration and payment.

[rsvpupdate]

<div class=\"rsvpdetails\">[rsvpdetails]<div>");

$template_forms = apply_filters('rsvpmaker_notification_template_forms',$template_forms);
if(empty($templates))
	return $template_forms;
if(isset($_GET['reset']))
	{
		$templates = $template_forms;
		update_option('rsvpmaker_notification_templates',$templates);
	}
else {
	//fill in the blanks
	foreach($template_forms as $slug => $form)
	{
	foreach($form as $field => $value)
		{
			if(empty($templates[$slug][$field]))
				$templates[$slug][$field] = $template_forms[$slug][$field];
		}
	}
}
return $templates;
}

function rsvpcount ($atts) {
global $wpdb;
global $post;
if(isset($atts['post_id']))
	$post_id = (int) $atts['post_id'];
elseif(!empty($atts) && is_numeric($atts))
	$post_id = $atts;
else
	$post_id = $post->ID;

if(!$post_id)
	return;
$sql = $wpdb->prepare("SELECT count(*) FROM %i WHERE event=%d AND yesno=1 ORDER BY id DESC",$wpdb->prefix."rsvpmaker",$post_id);
$total = (int) $wpdb->get_var($sql);
$rsvp_max = get_post_meta($post_id,'_rsvp_max',true);
$output = $total.' '. esc_html__( 'signed up so far.','rsvpmaker');
if($rsvp_max)
	$output .= ' '. esc_html__( 'Limit','rsvpmaker').': '.$rsvp_max;
return '<p class="signed_up">'.$output.'</p>';
}

function rsvp_message_via_template ($rsvpdata,$slug,$event) {
	include_once 'rsvpmaker-ical.php';
	global $rsvp_options;
	$templates = get_rsvpmaker_notification_templates();
	$mail['subject'] = $templates[$slug]['subject']; 
	$mail['html'] = $templates[$slug]['body']; 
	foreach($rsvpdata as $field => $value) {
		$mail['subject'] = str_replace('['.$field.']',$value,$mail['subject']);
		$mail['html'] = str_replace('['.$field.']',$value,$mail['html']);
	}
	if($rsvpdata['event_id']) {
		$event_title = get_the_title($rsvpdata['event_id']);
		$dateblock = rsvp_date_block_email( $rsvpdata['event_id'] );
		$mail['html'] = '<h1>'. esc_html($event_title).'</h1>'."\n".$dateblock."\n".$mail['html'];	
	}

	$mail['to'] = $rsvpdata['email'];
	$mail['from'] = $rsvp_options['rsvp_to'];
	$rsvp_id = isset($rsvpdata['rsvp_id']) ? intval($rsvpdata['rsvp_id']) : 0;
	$mail["ical"] = rsvpmaker_to_ical_email ($rsvpdata['event_id'], $mail['to'], $rsvp["email"], rsvpmaker_text_version($mail['html']), $rsvpdata['rsvp_id']);
	rsvpmaker_tx_email($event, $mail);
}	

function rsvp_notifications_via_template ($rsvp,$rsvp_to,$rsvpdata) {
global $post;
global $rsvp_options;
global $rsvpmaker_message_type;
include_once 'rsvpmaker-ical.php';

$confirm_on_payment = get_post_meta($post->ID,'_rsvp_confirmation_after_payment',true);
if($confirm_on_payment)
	return;
$send_confirmation = get_post_meta($post->ID,'_rsvp_rsvpmaker_send_confirmation_email',true);

$templates = get_rsvpmaker_notification_templates();

$notification_subject = $templates['notification']['subject']; 
foreach($rsvpdata as $field => $value)
	$notification_subject = str_replace('['.$field.']',$value,$notification_subject);

$notification_body = $templates['notification']['body']; 
foreach($rsvpdata as $field => $value)
	$notification_body = str_replace('['.$field.']',$value,$notification_body);

	$notification_body = rsvpmaker_email_html($notification_body);
	$notification_body .= "\n<p>".'<a href="'.esc_attr(admin_url('edit.php?post_type=rsvpmaker&page=rsvp_report&event='.$post->ID)).'">RSVP Report</a></p>';
	$rsvp_to_array = explode(",", $rsvp_to);
	$rsvp_to_array = apply_filters('rsvp_to_array',$rsvp_to_array);
	// error_log('rsvp_notifications_via_template rsvp_to_array: '.var_export($rsvp_to_array,true));
	$rsvpmaker_message_type = RSVP_MESSAGE_TYPE_NOTIFICATION;
	foreach($rsvp_to_array as $to)
	{
	$mail["to"] = trim($to);
	$mail['toname'] = get_bloginfo('name');
	$mail["from"] = $rsvp["email"];
	$mail["fromname"] = $rsvp["first"].' '.$rsvp["last"];
	$mail["subject"] = $notification_subject;
	$mail["html"] = wpautop($notification_body);
	$mail["message_type"] = RSVP_MESSAGE_TYPE_NOTIFICATION;
	// error_log('3650 rsvp_notifications_via_template sending to rsvpmaker_tx_email '.$mail["to"].' subject: '.$mail["subject"].' '.var_export($mail,true));
	rsvpmaker_tx_email($post, $mail);
	}

if(($send_confirmation ||!is_numeric($send_confirmation)) && $rsvpdata['yesno'] && empty($confirm_on_payment) )//if it hasn't been set to 0, send it
{
$confirmation_subject = $templates['confirmation']['subject']; 
foreach($rsvpdata as $field => $value)
	$confirmation_subject = str_replace('['.$field.']',$value,$confirmation_subject);

$confirmation_body = $templates['confirmation']['body'];
foreach($rsvpdata as $field => $value)
	$confirmation_body = str_replace('['.$field.']',$value,$confirmation_body);
	$confirmation_body = rsvpmaker_email_html($confirmation_body);
	$mail["html"] = wpautop($confirmation_body);
	if(isset($post->ID)) // not for replay
	{
		$mail["ical"] = rsvpmaker_to_ical_email ($post->ID, $rsvp_to, $rsvp["email"], rsvpmaker_text_version($confirmation_body));
		$event_title = get_the_title($post->ID);
		$dateblock = rsvp_date_block_email( $post->ID );
		$mail['html'] = '<h1>'. esc_html($event_title).'</h1>'."\n".$dateblock."\n".$mail['html'];
	} 
	$mail["to"] = $rsvp["email"];
	if(!empty($rsvp['first']))
		$mail['toname'] = $rsvp['first'].' '.$rsvp['last'];
	$mail["from"] = $rsvp_to_array[0];
	$mail["fromname"] = get_bloginfo('name');
	$mail["subject"] = $confirmation_subject;
	$mail["message_type"] = RSVP_MESSAGE_TYPE_CONFIRMATION;
	$rsvpmaker_message_type = RSVP_MESSAGE_TYPE_CONFIRMATION;
	rsvpmaker_tx_email($post, $mail);	
}

}

add_action('rsvp_nonpayment_delete','rsvp_nonpayment_delete', 10, 1);

function rsvp_nonpayment_delete($rsvp_id) {
	return;
	$rsvp_id = (int) $rsvp_id;
	if(!$rsvp_id)
		return;
	global $post;
	global $rsvp_options;
	global $wpdb;
	$sql = "SELECT * FROM ".$wpdb->prefix."rsvpmaker WHERE id=$rsvp_id";
	$rsvp = (array) $wpdb->get_row($sql);
	if(defined('RSVPMAKER_DEBUG')) error_log('nonpayment_delete check '.var_export($row,true));
	if(empty($rsvp['fee_total']) || $rsvp['fee_total'] == $rsvp['amountpaid']) {
		// error_log($rsvp['fee_total'].' == '.$rsvp['amountpaid']);
		return;
	}
	if($rsvp['amountpaid'] < 0.01) {
		$count = $wpdb->get_var($wpdb->prepare("SELECT count(*) FROM %i WHERE id=%d OR master_rsvp=%d",$wpdb->prefix."rsvpmaker",$rsvp_id,$rsvp_id));
		$archive = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE id=%d OR master_rsvp=%d",$wpdb->prefix."rsvpmaker",$rsvp_id,$rsvp_id));
		add_post_meta($rsvp['event'],'_rsvp_archive_'.$rsvp_id,$archive);
		$event = $wpdb->get_row($wpdb->prepare("SELECT post_title, date FROM %i WHERE event=%d",$wpdb->prefix."rsvpmaker_event",$rsvp['event']));
		$sql = $wpdb->prepare("SELECT * FROM %i WHERE id=%d OR master_rsvp=%d",$wpdb->prefix."rsvpmaker",$rsvp_id,$rsvp_id);
		add_post_meta($rsvp['event'],'rsvpmaker_unpaid',$wpdb->get_results($sql));
		$sql = $wpdb->prepare("DELETE FROM %i WHERE id=%d OR master_rsvp=%d",$wpdb->prefix."rsvpmaker",$rsvp_id,$rsvp_id);
		$wpdb->query($sql);
		$mail['to'] = $mail['from'] = get_option('admin_email');
		$mail['subject'] = "RSVP Deleted for Nonpayment ".$event->post_title.' '.$event->date;
		$mail['html'] = sprintf("<p>Deleted %d registrations associated with %s %s %s</p>",$count,$rsvp["first"],$rsvp["last"],$rsvp['email']);
		rsvpmailer($mail);
	} else {
		//paid something, but not enough
		$sql = $wpdb->prepare("SELECT * FROM %i WHERE id=%d OR master_rsvp=%d",$wpdb->prefix."rsvpmaker",$rsvp_id,$rsvp_id);
		add_post_meta($rsvp['event'],'rsvpmaker_unpaid',$wpdb->get_results($sql)); //preserve option of restoring record
		$snapshot = get_post_meta($rsvp['event'],'_rsvp_snapshot_'.$rsvp['id'].'_'.$rsvp['amountpaid'],true); //snapshot from when rsvp was fully paid
		if($snapshot) {
			// error_log('snapshot retrieved '.var_export($snapshot,true));
			$snapshot_text = var_export($snapshot,true);
			$snap = (array) array_shift($snapshot);
			$wpdb->update($wpdb->prefix.'rsvpmaker',$snap,array('id'=>$rsvp_id));
			$wpdb->delete($wpdb->prefix.'rsvpmaker',array('master_rsvp'=>$rsvp_id));
			foreach($snapshot as $snap) {
				$snap = (array) $snap;
				$wpdb->insert($wpdb->prefix.'rsvpmaker',$snap);
			}	
			$mail['to'] = $mail['from'] = get_option('admin_email');
			$mail['subject'] = "RSVP Updated Entries Deleted for Nonpayment ".$event->post_title.' '.$event->date;
			$mail['html'] = sprintf("<p>Record restored to previous status</p><pre>%s</pre>",$snapshot_text);
			rsvpmailer($mail);	
		}
	}
}

function rsvp_payment_reminder ($rsvp_id) {
return;
global $post;
global $rsvp_options;
global $wpdb;
$sql = $wpdb->prepare("SELECT * FROM %i WHERE id=%d",$wpdb->prefix."rsvpmaker",$rsvp_id);
$rsvp = (array) $wpdb->get_row($sql);
$post = get_post($rsvp['event']);
$rsvpdata = unserialize($rsvp['details']);
if($rsvp['fee_total'] <= $rsvp['amountpaid'])
	return;

$details = '';

if(!empty($rsvp_options['cancel_unpaid_hours'])) {
	$details =  esc_html__( 'If not paid, your registration will expire at','rsvpmaker').' '.rsvpmaker_date($rsvp_options['short_date'].' '.$rsvp_options['time_format'],$t)."\n\n";
	$t = wp_next_scheduled( 'rsvp_nonpayment_delete',array($rsvp_id) );
	if($t)
		wp_unschedule_event($t,'rsvp_nonpayment_delete',array($rsvp_id));
	$t = time() + ($rsvp_options['cancel_unpaid_hours'] * HOUR_IN_SECONDS);
	wp_schedule_single_event($t,'rsvp_nonpayment_delete',array($rsvp_id));
}

foreach($rsvpdata as $label => $value)
	$details .= sprintf('%s: %s'."\n",$label,$value);;

$templates = get_rsvpmaker_notification_templates();
$rsvp_to = get_post_meta($post->ID,'_rsvp_to',true);
$rsvp_to_array = explode(",", $rsvp_to);
$notification_subject = $templates['payment_reminder']['subject']; 
foreach($rsvpdata as $field => $value)
	$notification_subject = str_replace('['.$field.']',$value,$notification_subject);

$notification_body = $templates['payment_reminder']['body']; 
foreach($rsvpdata as $field => $value)
	$notification_body = str_replace('['.$field.']',$value,$notification_body);
$notification_body = str_replace('[rsvpdetails]',$details,$notification_body);

$url = get_permalink($rsvp['event']);
$url = add_query_arg('rsvp',$rsvp['id'],$url);
$url = add_query_arg('k',rsvpmaker_update_key($rsvp['id'],$rsvp['event']),$url);
$url = add_query_arg('e',$rsvp['email'],$url);

$notification_body = str_replace('[rsvpupdate]',sprintf('<a href="%s">Complete Registration</a>',$url),$notification_body);

$notification_body = rsvpmaker_email_html($notification_body);
$mail["to"] = $rsvp['email'];
if(!empty($rsvp['first']))
	$mail['toname'] = $rsvp['first'].' '.$rsvp['last'];
$mail["from"] = $rsvp_to_array[0];
$mail["fromname"] = get_bloginfo('name');
$mail["subject"] = $notification_subject;
$mail["html"] = wpautop($notification_body);
rsvpmaker_tx_email($post, $mail);
}

function rsvp_confirmation_after_payment ($rsvp_id) {
	include_once 'rsvpmaker-ical.php';
	global $post;
	global $rsvp_options;
	global $wpdb;
	global $rsvpmaker_message_type;
	$rsvp_id = intval($rsvp_id);
	$sql = "SELECT * FROM ".$wpdb->prefix."rsvpmaker WHERE id=".intval($rsvp_id);
	$rsvp = (array) $wpdb->get_row($sql);
	$post = get_post($rsvp['event']);
	$rsvpdata = unserialize($rsvp['details']);
	if(empty($rsvpdata['rsvptitle']))
		$rsvpdata['rsvptitle'] = get_the_title($rsvp['event']);
	if(empty($rsvpdata['rsvpdate']))
		$rsvpdata['rsvpdate'] = get_rsvp_date($rsvp['event'],'long_date');
	elseif(strpos($rsvpdata['rsvpdate'],':'))
		$rsvpdata['rsvpdate'] = rsvpmaker_date($rsvp_options['long_date'],rsvpmaker_strtotime($rsvpdata['rsvpdate']));

	$details = rsvpmaker_guestparty($rsvp_id, true);

	$templates = get_rsvpmaker_notification_templates();
	$rsvp_to = get_post_meta($post->ID,'_rsvp_to',true);
	$rsvp_to_array = explode(",", $rsvp_to);
	$rsvpdata['rsvpmessage'] = '';
	$message_id = get_post_meta($post->ID,'_rsvp_confirm',true);
	if($message_id)
	{
	  $message_post = get_post($message_id);
	  $rsvpdata['rsvpmessage'] .= rsvpmaker_email_html($message_post->post_content)."\n\n";
	}
	$message_id = get_post_meta($post->ID,'payment_confirmation_message',true);
	if($message_id)
	{
	  $message_post = get_post($message_id);
	  $rsvpdata['rsvpmessage'] .= rsvpmaker_email_html($message_post->post_content);
	}

	$notification_subject = $templates['confirmation_after_payment']['subject'];
	foreach($rsvpdata as $field => $value)
		$notification_subject = str_replace('['.$field.']',$value,$notification_subject);

	$notification_body = $templates['confirmation_after_payment']['body']; 
	foreach($rsvpdata as $field => $value)
		$notification_body = str_replace('['.$field.']',$value,$notification_body);
	$notification_body = str_replace('[rsvpdetails]',$details,$notification_body);

	$rsvp_options['rsvplink'] = get_rsvp_link( $rsvp['event'], false, $rsvp['email'], $rsvp['id'] );
	$rsvpupdate_link = preg_replace( '/#rsvpnow">[^<]+/', '#rsvpnow">' . $rsvp_options['update_rsvp'],$rsvp_options['rsvplink']);
	if ( ! empty( $rsvp['fee_total'] ) ) {
		$rsvpupdate_link .= '<p><em>' .  esc_html__( 'Updating your RSVP will recalculate your total. Previous payments are credited, and any new balance due will be shown before payment.', 'rsvpmaker' ) . '</em></p>';
	}

	$notification_body = str_replace('[rsvpupdate]',$rsvpupdate_link,$notification_body);
	$notification_body = rsvpmaker_email_html($notification_body);

	$mail["to"] = $rsvp['email'];
	if(!empty($rsvp['first']))
		$mail['toname'] = $rsvp['first'].' '.$rsvp['last'];
	$mail["from"] = $rsvp_to_array[0];
	$mail["fromname"] = get_bloginfo('name');
	$mail["ical"] = rsvpmaker_to_ical_email ($post->ID, $rsvp_to, $rsvp["email"]);
	$mail["subject"] = $notification_subject;
	$mail["html"] = $payment_confirmation_message . wpautop($notification_body);
	$mail["message_type"] = RSVP_MESSAGE_TYPE_CONFIRMATION;
	$rsvpmaker_message_type = RSVP_MESSAGE_TYPE_CONFIRMATION;
	rsvpmaker_tx_email($post, $mail);	
}

add_action('rsvp_payment_reminder','rsvp_payment_reminder',10,1);

function rsvpmaker_payment_reminder_cron ($rsvp_id) {
	$time = rsvpmaker_strtotime('+10 minutes');
	wp_clear_scheduled_hook( 'rsvp_payment_reminder',array($rsvp_id) );
	wp_schedule_single_event($time,'rsvp_payment_reminder',array($rsvp_id));
}

function rsvpmaker_previewtest () {
		rsvpmaker_cron_email_preview(array('post_id' => (int) $_GET['rsvpmaker_cron_email_preview']));
		die('preview end');
}


//weed out filters that don't belong in email
function rsvpmaker_email_content_minfilters() {
	global $wp_filter, $post, $email_context;
	$log = '';
		$corefilters = array('convert_chars','wpautop','wptexturize','event_content','
		wp_make_content_images_responsive');
		foreach($wp_filter["the_content"] as $priority => $filters)
			foreach($filters as $name => $details)
				{
				if(!in_array($name,$corefilters) && !strpos($name,'hortcode') && !strpos($name,'lock'))//don't mess with block/shortcode processing
					{
					$r = remove_filter( 'the_content', $name, $priority );
					}
				}	
}


function rsvpmaker_event_title_link () {
	global $post, $rsvp_options;
	$time_format = $rsvp_options["time_format"];
	$add_timezone = get_post_meta($post->ID,'_add_timezone',true);	
	if(!strpos($time_format,'T') && $add_timezone )
		{
		$time_format .= ' T';
		}
	$t = get_rsvpmaker_timestamp($post->ID);
	$display_date = mb_convert_encoding(rsvpmaker_date($rsvp_options["long_date"].' '.$time_format,$t),'UTF-8');
	$permalink = get_permalink($post->ID);
	return sprintf('<p class="event-title-link"><a href="%s">%s - %s</a></p>',$permalink, esc_html($post->post_title), esc_html($display_date));
}


function rsvptitle_shortcode($atts) {
	global $post;
	return  esc_html($post->post_title);
}

function rsvpdate_shortcode($atts = array()) {
	global $post, $rsvp_options;
	$format = empty($atts['format']) ? $rsvp_options['long_date'] : $atts['format'];
	$daterow = get_rsvpmaker_event($post->ID);
	if(!$daterow)
		return;
	$start_date = preg_replace('/ .+/','',$daterow->date);//date not time
	$end_date = preg_replace('/ .+/','',$daterow->enddate);//date not time
	$t = (int) $daterow->ts_start;
	if($start_date == $end_date){
		return rsvpmaker_date($format,$t);
	}
	else {
		$endt = (int) $daterow->ts_end;
		return rsvpmaker_date($format,$t).' - '.rsvpmaker_date($format,$endt);
	}
}

function rsvpdatetime_shortcode($atts) {
	global $post, $rsvp_options;
	$format = empty($atts['format']) ? $rsvp_options['long_date'].' '.$rsvp_options['time_format'] : $atts['format'];
	$t = get_rsvpmaker_timestamp($post->ID);
	return rsvpmaker_date($format,$t);
}


function rsvpmailer_preview($atts = array()) {
global $post, $rsvpmaker_tx_content;
$preview = get_post_meta($post->ID,'_rsvpmailer_preview',true);
if(empty($preview)) {
if(!empty($rsvpmaker_tx_content))
	$preview = $rsvpmaker_tx_content;
else {
	$parts = explode('*|',$post->post_content);
	$preview = $parts[0];
	$preview = str_replace('>',"> ",$preview);
}
$preview = trim(strip_tags($preview));
$preview = preg_replace('/[\s]{2,}/'," ",$preview);
$preview = html_entity_decode($preview);
$preview = preg_replace("/[^[:alnum:][:space:]\.\?\!\:]/u", '', $preview);
if(strlen($preview) > 200)
	$preview = substr($preview,0,200).' ...';
}
return $preview;
}

add_shortcode('rsvpmailer_preview','rsvpmailer_preview');

function rsvpmailer_block_styles() {
	global $rsvmailer_css;
	if(!empty($rsvmailer_css))
		return $rsvmailer_css;
	$site_url = site_url();
	$updir = wp_get_upload_dir()['basedir'];
	$home_path = preg_replace('/wp-content.+/','',$updir);
	$wp_styles = wp_styles();
	$combined = '';
	foreach($wp_styles->queue as $handle) {
		$item = $wp_styles->registered[$handle]->src;
		$combined .= "/* url $item */\n";
		if(strpos($item,'ttp') && !strpos($item,$_SERVER['SERVER_NAME']))
			continue; // ignore reference to external domains
		$item = $home_path.str_replace($site_url,'',$item);
		if(strpos($home_path,'\\'))
			$item = str_replace('/','\\',$item);
		$item = str_replace("//","/",$item);
		$item = str_replace("\\\\","\\",$item);
		$combined .= "/* path $item */\n";
		$combined .= file_get_contents($item)."\n";
	}
	$combined = rsvpmailer_clean_css($combined);
	return $combined;
}

//remove styles emogrifier chokes on
function rsvpmailer_clean_css($content) {
	//nonesuch ignored by inliner 'any-link','first-of-type','last-of-type','nth-last-of-type','only-of-type','optional','required'
	$unsupported = array('last-of-type','first-of-type','only-of-type');//
	foreach($unsupported as $bad) {
		$content = str_replace(':'.$bad,'nonesuch',$content); // remove pseudo references emogrifier chokes on
	}
	//$content = str_replace('*','nonesuch',$content); // remove all wildcard references
	$content = str_replace('menu','nonesuch',$content); // remove all menu references
	$content = preg_replace('/\bbody/','nonesuch',$content);
	return $content;
}

/* deprecated */
function rsvpmaker_included_styles () {
	return;
	global $rsvpemail_styles;
	if(!empty($rsvpemail_styles))
		return $rsvpemail_styles;

	$rsvpemail_styles = '/* =WordPress Core
	-------------------------------------------------------------- */
	.alignnone {
		margin: 5px 20px 20px 0;
	}

	.aligncenter,
	div.aligncenter {
		display: block;
		margin: 5px auto 5px auto;
	}

	.alignright {
		float:right;
		margin: 5px 0 20px 20px;
	}

	.alignleft {
		float: left;
		margin: 5px 20px 20px 0;
	}

	a img.alignright {
		float: right;
		margin: 5px 0 20px 20px;
	}

	a img.alignnone {
		margin: 5px 20px 20px 0;
	}

	a img.alignleft {
		float: left;
		margin: 5px 20px 20px 0;
	}

	a img.aligncenter {
		display: block;
		margin-left: auto;
		margin-right: auto;
	}

	.wp-caption {
		background: #fff;
		border: 1px solid #f0f0f0;
		max-width: 96%; /* Image does not overflow the content area */
		padding: 5px 3px 10px;
		text-align: center;
	}

	.wp-caption.alignnone {
		margin: 5px 20px 20px 0;
	}

	.wp-caption.alignleft {
		margin: 5px 20px 20px 0;
	}

	.wp-caption.alignright {
		margin: 5px 0 20px 20px;
	}

	.wp-caption img {
		border: 0 none;
		height: auto;
		margin: 0;
		max-width: 98.5%;
		padding: 0;
		width: auto;
	}

	.wp-caption p.wp-caption-text {
		font-size: 11px;
		line-height: 17px;
		margin: 0;
		padding: 0 4px 5px;
	}
	#email-content {
		background-color: #fff !important;
		color: #000 !important;
		max-width: 600px;
		margin-left: auto;
		margin-right: auto;
		padding: 10px;
	}
	body {
		background-color: #fff;
		color: #000;
		font-weight: normal;
		font-size: initial;
	}
	.has-background {
		padding: 5px;
	}
	a {
		display: inline-block !important;
		color: darkblue;
		text-decoration: underline;
	}
	#messagefooter {
		margin-top: 20px;
		padding: 20px;
		background-color: #eee;
		color: #222;
	}
	img {
		max-width: 95% !important;
	}
	';

	//add common block styles
	$rsvpemail_styles .= rsvpmailer_block_styles();
	$extra_email_styles = get_option('extra_email_styles');
	if(!empty($extra_email_styles))
		$rsvpemail_styles .= "\n".$extra_email_styles."\n";
	$dir = get_stylesheet_directory();
	$rsvmailer_css = $dir.'/rsvpemail-editor-style.css';
	file_put_contents($rsvmailer_css,$rsvpemail_styles);
	return $rsvpemail_styles;
	}

	function show_rsvpmaker_included_styles () {
			echo '<pre>';
			echo wp_kses_post(rsvpmaker_included_styles());
			echo '</pre>';
			die();
	}

function rsvpmaker_template_inline($query_post_id = 0) {

		global $post;
		global $email_styles;
		global $custom_fields;
		global $email_context;
		global $chimp_options;
		global $wp_query;
		global $email_context;	
		$email_context = true;
		rsvpmaker_email_content_minfilters();
		$wp_query_backup = $wp_query;
		if($query_post_id)
		{
			query_posts('post_type=rsvpemail&p='.$query_post_id);
		}

		ob_start();
		wp_head();
		$head = ob_get_clean();

		ob_start();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?> >
		<head>
		<title>*|MC:SUBJECT|*</title>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
		<style id="imported">
	<?php
	echo wp_kses_post(rsvpmaker_included_styles());
	?>
	</style>
		</head>
		<body class="rsvpmailer" >
		<!-- controls go here -->
		<article>
		<div class="entry-content">
		<div id="email-content" style="padding:5px;margin-left:auto;margin-right:auto;border:thin solid gray;box-sizing:border-box;width:100%;">

		<!-- editors note goes here -->

			<?php
			//print_r($post);
			the_post();
			$content = get_the_content();
			$head_pattern = '/<head\b[^>]*>(.*?)<\/head>/is';
echo wp_kses_post( preg_replace_callback($head_pattern, function($matches) {
    // $matches[1] contains everything strictly *inside* the <head> tags
    $head_contents = $matches[1];
    
    // Target the <style>...</style> block inside the head contents
    $style_pattern = '/<style\b[^>]*>.*?<\/style>/is';
    
    if (preg_match($style_pattern, $head_contents, $style_matches)) {
        // Remove line endings from the matched style block
        $flattened_style = str_replace(array("\r", "\n"), '', $style_matches[0]);
        
        // Return only the flattened style block (replacing the whole head section)
        return $flattened_style;
    }
    
    // If no style block was found, return nothing (empties the head)
    return '';
}, $content) );
			if(!strpos($post->post_content,'*|LIST:DESCRIPTION|*'))
			{
			?>

	<div id="messagefooter">
	*|LIST:DESCRIPTION|*<br>
	<br>
	<a href="*|UNSUB|*">Unsubscribe</a> *|EMAIL|* from this list <span style="display: none">*|UNSUB|*</span>
	<br>
	<!-- mailchimp -->
	*|LIST:COMPANY|*<br>
	*|LIST:ADDRESS|*<br>
	<em>Copyright (C) *|CURRENT_YEAR|* *|LIST:COMPANY|* All rights reserved.</em><br>    
*|REWARDS|*</div>
<?php
		}
	?>
		</div>
		</div>
		</article>
		</body>
		</html>
		<?php
		$content = ob_get_clean();
		$content = rsvpmaker_email_html($content,$post->ID);
		$content = rsvpmaker_youtube_email($content);
update_post_meta($post->ID,'_rsvpmail_text',rsvpmaker_text_version($content));
$wp_query = $wp_query_backup;
return $content;
}

function rsvpmaker_disable_image_lazy_loading_for_email( $default, $tag_name, $context ) {
	global $post;
    if ( isset($post->post_type) && $post->post_type == 'rsvpemail' ) {
        return false;
    }
    return $default;
}
 add_filter(
    'wp_lazy_loading_enabled',
    'rsvpmaker_disable_image_lazy_loading_for_email',
    999,
    3
);
//jetpack
 add_filter(
    'lazy_load_is_enabled',
    'rsvpmaker_disable_image_lazy_loading_for_email',
    999,
    3
);

function rsvpmaker_get_style_substitutions_file() {
	$subs = rsvpmaker_get_style_substitutions();
	$output = '';
	$rsvpmaker_custom_email_tag_styles = get_option('rsvpmaker_custom_email_tag_styles');
	if(is_array($rsvpmaker_custom_email_tag_styles)) {
		foreach($rsvpmaker_custom_email_tag_styles as $tag => $style) {
			if('a' != $tag)
				$output .= ".editor-styles-wrapper ".$tag." {".$style."}\n";
		}
	}
	$editor_link_style = empty($rsvpmaker_custom_email_tag_styles['a']) ? 'color:darkblue' : $rsvpmaker_custom_email_tag_styles['a'];
	//$output .= '.editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent a:where(:not(.wp-element-button)) {'.$editor_link_style."}\n";
	$output .= '.editor-styles-wrapper .wp-block-post-content a:where(:not(.wp-element-button)) {'.$editor_link_style." !important}\n";
	foreach($subs as $class => $style)
		$output .= ".editor-styles-wrapper .".$class." {".$style."}\n";
	if(isset($subs['headline-link'])) {
		$output .= 	'.editor-styles-wrapper .wp-block-post-content h1>a.headline-link:where(:not(.wp-element-button)) {'.$subs['headline-link']."}\n";
		$output .= 	'.editor-styles-wrapper .wp-block-post-content h2>a.headline-link:where(:not(.wp-element-button)) {'.$subs['headline-link']."}\n";
		$output .= 	'.editor-styles-wrapper .wp-block-post-content h3>a.headline-link:where(:not(.wp-element-button)) {'.$subs['headline-link']."}\n";
	}
	$output .= "cite {font-style: italic;}\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-columns,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-columns {display:flex !important;gap:12px;align-items:flex-start;flex-wrap:nowrap;}\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-column,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-column {display:block !important;flex:1 1 0;min-width:0;max-width:none !important;width:auto !important;}\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-group.is-layout-flex,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-group.is-layout-flex {display:flex !important;flex-wrap:nowrap;align-items:flex-start;gap:12px;}\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-group.is-layout-flex > *,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-group.is-layout-flex > * {display:block !important;min-width:0;flex:0 1 auto;}\n";
	$output .= ".editor-styles-wrapper .wp-block-group.is-layout-flex,\n";
	$output .= ".editor-styles-wrapper .wp-block-group.wp-block-group-is-layout-flex {display:flex !important;flex-direction:row !important;flex-wrap:nowrap !important;align-items:flex-start !important;gap:12px;}\n";
	$output .= ".editor-styles-wrapper .wp-block-group.is-layout-flex > *,\n";
	$output .= ".editor-styles-wrapper .wp-block-group.wp-block-group-is-layout-flex > * {display:block !important;flex:0 1 auto !important;min-width:0 !important;max-width:none !important;}\n";
	$output .= "@media (max-width: 782px) {\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-columns,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-columns {display:block !important;}\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-column,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-column {display:block !important;width:100% !important;max-width:100% !important;}\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailcontent .wp-block-group.is-layout-flex,\n";
	$output .= ".editor-styles-wrapper .wp-block-post-content .wp-block-rsvpmaker-emailbody .wp-block-group.is-layout-flex {display:block !important;}\n";
	$output .= ".editor-styles-wrapper .wp-block-group.is-layout-flex,\n";
	$output .= ".editor-styles-wrapper .wp-block-group.wp-block-group-is-layout-flex {display:block !important;}\n";
	$output .= "}\n";
	$tooltips = array(
		'wp-block-columns' => 'In email, support for the columns block is limited to two equal width columns',
		'wp-block-group' => 'Row layout in group blocks is shown in the editor, but final email rendering may vary by email client.',
	);
	foreach($tooltips as $class => $tip) {
		$output .= '.editor-styles-wrapper div.'.$class.'::before {
			content: "'.$tip.'";
		}';
		$prefix[] = '.editor-styles-wrapper div.'.$class.'::before';
		$hover[] = '.editor-styles-wrapper div.'.$class.':hover::before';
	}

	$output .= implode(", \n",$prefix).'
	{
position:absolute;

  /* vertically center */
  top:50%;
  transform:translateY(-50%);

  /* move to right */
  left:100%;
  margin-left:15px; /* and add a small left margin */

  /* basic styles */
  width:200px;
  padding:10px;
  border-radius:10px;
  background:#000;
  color: #fff;
  text-align:center;

  display:none; /* hide by default */
}
'.implode(", \n",$hover).'
{
	display: block;
}
.editor-styles-wrapper h1.editor-post-title__input {
	width: 95%;
	max-width: 95%;
	font-size: 28px;
	margin-left:auto;
	margin-right:auto;
	background-color: #fff;
	color: #000;
}
.editor-styles-wrapper ul, li {
	margin-left: 5px;
}
.editor-styles-wrapper, .editor-styles-wrapper div, .editor-styles-wrapper p {
'.$subs['wp-block-rsvpmaker-emailbody'].'
}
.editor-styles-wrapper {
background-color: #ffffff;
color: #000000;
}
body {
	--wp--preset--color--primary: #FFFFFF;--wp--preset--color--secondary: #000000;--wp--preset--color--tertiary: #F6F6F6;
}
';
	$upload_dir   = wp_upload_dir(); 
	if ( ! empty( $upload_dir['basedir'] ) ) {
		$fname = $upload_dir['basedir'].'/rsvpmailer-editor.css';
		file_put_contents($fname, $output);
		return $upload_dir['baseurl'].'/rsvpmailer-editor.css';
	}
	return false;
}

function rsvpmailer_gutenberg_editor_css()
{
if(!is_admin())
	return;
global $post;
if(!is_rsvpemail())
	return;
wp_deregister_style('wp-reset-editor-styles');
wp_dequeue_style( 'global-styles' );
global $wp_styles;
//add back core styles
wp_default_styles($wp_styles);
	$css = rsvpmaker_get_style_substitutions_file();
	$version = get_rsvpversion();
	$upload_dir = wp_upload_dir();
	if ( ! empty( $upload_dir['basedir'] ) ) {
		$fname = $upload_dir['basedir'] . '/rsvpmailer-editor.css';
		if ( file_exists( $fname ) ) {
			$version = (string) filemtime( $fname );
		}
	}
	wp_enqueue_style('rsvpmailer-editor-css', $css, [], $version);
}
add_action('enqueue_block_assets', 'rsvpmailer_gutenberg_editor_css',1);

function rsvpmaker_get_style_substitutions() {
	global $style_sub;
	if(empty($style_sub)) {
		$colors = array(
			'cool-gray' => '#A9B2B1', //wordpress defaults
			'dark_gray' => '#28303D',
			'gray'      => '#39414D',
			'green'     => '#D1E4DD',
			'blue'      => '#D1DFE4',
			'purple'    => '#D1D1E4',
			'red'       => '#E4D1D1',
			'orange'    => '#E4DAD1',
			'yellow'    => '#EEEADD',
			'aliceblue'=>'#f0f8ff',
			'true-maroon' => '#772432', //toastmasters
			'loyal-blue' => '#004165',
			'happy-yellow' => '#F2DF74',
			'antiquewhite'=>'#faebd7', //css defaults
			'aqua'=>'#00ffff',
			'aquamarine'=>'#7fffd4',
			'azure'=>'#f0ffff',
			'beige'=>'#f5f5dc',
			'bisque'=>'#ffe4c4',
			'black'=>'#000000',
			'blanchedalmond'=>'#ffebcd',
			'blueviolet'=>'#8a2be2',
			'brown'=>'#a52a2a',
			'burlywood'=>'#deb887',
			'cadetblue'=>'#5f9ea0',
			'chartreuse'=>'#7fff00',
			'chocolate'=>'#d2691e',
			'coral'=>'#ff7f50',
			'cornflowerblue'=>'#6495ed',
			'cornsilk'=>'#fff8dc',
			'crimson'=>'#dc143c',
			'cyan'=>'#00ffff',
			'darkblue'=>'#00008b',
			'darkcyan'=>'#008b8b',
			'darkgoldenrod'=>'#b8860b',
			'darkgray'=>'#a9a9a9',
			'darkgrey'=>'#a9a9a9',
			'darkgreen'=>'#006400',
			'darkkhaki'=>'#bdb76b',
			'darkmagenta'=>'#8b008b',
			'darkolivegreen'=>'#556b2f',
			'darkorange'=>'#ff8c00',
			'darkorchid'=>'#9932cc',
			'darkred'=>'#8b0000',
			'darksalmon'=>'#e9967a',
			'darkseagreen'=>'#8fbc8f',
			'darkslateblue'=>'#483d8b',
			'darkslategray'=>'#2f4f4f',
			'darkslategrey'=>'#2f4f4f',
			'darkturquoise'=>'#00ced1',
			'darkviolet'=>'#9400d3',
			'deeppink'=>'#ff1493',
			'deepskyblue'=>'#00bfff',
			'dimgray'=>'#696969',
			'dimgrey'=>'#696969',
			'dodgerblue'=>'#1e90ff',
			'firebrick'=>'#b22222',
			'floralwhite'=>'#fffaf0',
			'forestgreen'=>'#228b22',
			'fuchsia'=>'#ff00ff',
			'gainsboro'=>'#dcdcdc',
			'ghostwhite'=>'#f8f8ff',
			'gold'=>'#ffd700',
			'goldenrod'=>'#daa520',
			'grey'=>'#808080',
			'greenyellow'=>'#adff2f',
			'honeydew'=>'#f0fff0',
			'hotpink'=>'#ff69b4',
			'indianred '=>'#cd5c5c',
			'indigo '=>'#4b0082',
			'ivory'=>'#fffff0',
			'khaki'=>'#f0e68c',
			'lavender'=>'#e6e6fa',
			'lavenderblush'=>'#fff0f5',
			'lawngreen'=>'#7cfc00',
			'lemonchiffon'=>'#fffacd',
			'lightblue'=>'#add8e6',
			'lightcoral'=>'#f08080',
			'lightcyan'=>'#e0ffff',
			'lightgoldenrodyellow'=>'#fafad2',
			'lightgray'=>'#d3d3d3',
			'lightgrey'=>'#d3d3d3',
			'lightgreen'=>'#90ee90',
			'lightpink'=>'#ffb6c1',
			'lightsalmon'=>'#ffa07a',
			'lightseagreen'=>'#20b2aa',
			'lightskyblue'=>'#87cefa',
			'lightslategray'=>'#778899',
			'lightslategrey'=>'#778899',
			'lightsteelblue'=>'#b0c4de',
			'lightyellow'=>'#ffffe0',
			'lime'=>'#00ff00',
			'limegreen'=>'#32cd32',
			'linen'=>'#faf0e6',
			'magenta'=>'#ff00ff',
			'maroon'=>'#800000',
			'mediumaquamarine'=>'#66cdaa',
			'mediumblue'=>'#0000cd',
			'mediumorchid'=>'#ba55d3',
			'mediumpurple'=>'#9370d8',
			'mediumseagreen'=>'#3cb371',
			'mediumslateblue'=>'#7b68ee',
			'mediumspringgreen'=>'#00fa9a',
			'mediumturquoise'=>'#48d1cc',
			'mediumvioletred'=>'#c71585',
			'midnightblue'=>'#191970',
			'mintcream'=>'#f5fffa',
			'mistyrose'=>'#ffe4e1',
			'moccasin'=>'#ffe4b5',
			'navajowhite'=>'#ffdead',
			'navy'=>'#000080',
			'oldlace'=>'#fdf5e6',
			'olive'=>'#808000',
			'olivedrab'=>'#6b8e23',
			'orangered'=>'#ff4500',
			'orchid'=>'#da70d6',
			'palegoldenrod'=>'#eee8aa',
			'palegreen'=>'#98fb98',
			'paleturquoise'=>'#afeeee',
			'palevioletred'=>'#d87093',
			'papayawhip'=>'#ffefd5',
			'peachpuff'=>'#ffdab9',
			'peru'=>'#cd853f',
			'pink'=>'#ffc0cb',
			'plum'=>'#dda0dd',
			'powderblue'=>'#b0e0e6',
			'rosybrown'=>'#bc8f8f',
			'royalblue'=>'#4169e1',
			'saddlebrown'=>'#8b4513',
			'salmon'=>'#fa8072',
			'sandybrown'=>'#f4a460',
			'seagreen'=>'#2e8b57',
			'seashell'=>'#fff5ee',
			'sienna'=>'#a0522d',
			'silver'=>'#c0c0c0',
			'skyblue'=>'#87ceeb',
			'slateblue'=>'#6a5acd',
			'slategray'=>'#708090',
			'slategrey'=>'#708090',
			'snow'=>'#fffafa',
			'springgreen'=>'#00ff7f',
			'steelblue'=>'#4682b4',
			'tan'=>'#d2b48c',
			'teal'=>'#008080',
			'thistle'=>'#d8bfd8',
			'tomato'=>'#ff6347',
			'turquoise'=>'#40e0d0',
			'violet'=>'#ee82ee',
			'wheat'=>'#f5deb3',
			'white'=>'#ffffff',
			'whitesmoke'=>'#f5f5f5',
			'yellowgreen'=>'#9acd32',

				);
			foreach($colors as $index => $color) {
				if(strpos($index,'light') !== false)
					{
						$index = str_replace('light','light-',$index);
						$colors[$index] = $color;
					}
				if(strpos($index,'dark') !== false)
					{
						$index = str_replace('dark','dark-',$index);
						$colors[$index] = $color;
					}
				if(strpos($index,'medium') !== false)
					{
						$index = str_replace('medium','medium-',$index);
						$colors[$index] = $color;
					}
			}
			$theme_style = rsvpmail_filter_style_json();
			$theme_colors = $theme_style['colors'];
			if(!empty($theme_colors)) {
				foreach($theme_colors as $index => $value) {
					$colors[$index] = $value;
				}
			}

			$style_sub = array(
				'has-text-align-center'=>'text-align: center',
				'has-text-align-left'=>'text-align: left',
				'has-text-align-right'=>'text-align: right',
				'has-text-align-justify'=>'text-align: justify',
				'aligncenter'=>'text-align: center',
				'alignright'=>'float: right; padding-left: 10px; margin-left: 10px;',
				'alignleft'=>'float: left; padding-right:10px; margin-right: 10px;',
				'alignwide'=>'width:100%;max-width:100%;margin-left:auto;margin-right:auto;',
				'alignfull'=>'width:100%;max-width:100%;margin-left:auto;margin-right:auto;',
				'wp-block-media-text' => 'direction: ltr;display: grid;grid-template-columns: 50% 1fr;grid-template-rows: auto;grid-column: 1;grid-row: 1;margin: 0;align-self: center;',
				'wp-block-media-text__media'=>'grid-column: 1;grid-row: 1;margin: 0;align-self: center;', 
				'wp-block-media-text__content'=>'direction: ltr;grid-column: 2;grid-row: 1;padding: 0 8%;align-self:center;word-break: break-word;',
				'wp-block-button__link' => 'transition: background 150ms ease-in-out;border: none;font-size: 0.88889em; font-family:-apple-system,BlinkMacSystemFont,sans-serif;line-height: 1.2;box-sizing: border-box;font-weight: bold;text-decoration: none;padding: 0.76rem 1rem !important;outline: none; background-color: #0073aa; color: #fff !important; border-radius: 5px;',
				'wp-block-button' => 'display: inline-block; margin: 1em;',
				'wp-block-buttons' => 'display:block;text-align:left;margin:1em 0;',
				'is-content-justification-center' => 'text-align:center;',
				'is-content-justification-right' => 'text-align:right;',
				'is-content-justification-left' => 'text-align:left;',
				'is-content-justification-space-between' => 'text-align:left;',
				'is-content-justification-space-around' => 'text-align:center;',
				'is-content-justification-space-evenly' => 'text-align:center;',
				'has-large-font-size' => 'font-size: large;',
				'has-huge-font-size' => 'font-size: xx-large;',
				'has-small-font-size' => 'font-size: small;',
				'has-medium-font-size' => 'font-size: 1.125em;',
				'has-normal-font-size' => 'font-size: 1em;',
				'wp-block-pullquote' => 'font-size: xx-large;text-align:center; font-style: normal;',
				'wp-block-quote' => 'margin: 0.5em 0; padding: 0.25em 0.75em; border-left: 4px solid #ccc;',
				'wp-block-separator' => 'border:0;border-top:1px solid #d0d7de;margin:1.25em 0;',
				'wp-block-spacer' => 'line-height:1px;font-size:1px;',
				'wp-block-columns' => 'display:block !important;margin:0;padding:0;width:100%;font-size:0;line-height:0;text-align:left;',
				'wp-block-column' => 'vertical-align:top;display:inline-block;padding:5px 6px;box-sizing:border-box;font-size:initial;line-height:normal;text-align:left;width:100%;',
				'is-vertically-aligned-top' => 'vertical-align:top;',
				'is-vertically-aligned-center' => 'vertical-align:middle;',
				'is-vertically-aligned-bottom' => 'vertical-align:bottom;',
				'wp-block-group' => 'width:100%;box-sizing:border-box;',
				'wp-block-cover' => 'width:100%;box-sizing:border-box;padding:20px 15px;background-position:center center;background-size:cover;',
				'wp-block-cover__inner-container' => 'width:100%;',
				'wp-block-table' => 'width:100%;border-collapse:collapse;',
				'wp-block-image' => 'margin:0 0 1em 0;text-align:center;',
				'wp-block-gallery' => 'display:block;width:100%;',
				'wp-block-gallery-item' => 'display:block;width:100%;margin:0 0 12px 0;',
				'wp-block-social-links' => 'list-style:none;margin:0;padding:0;',
				'wp-social-link' => 'display:inline-block;margin-right:8px;',
				'wp-block-post-featured-image' => 'display:block;text-align:center;margin:0 0 1em 0;',
				'wp-block-post-excerpt' => 'margin:0 0 1em 0;',
				'wp-block-post-date' => 'font-size:0.9em;color:#555;',
				'wp-block-post-author-name' => 'font-size:0.9em;color:#555;',
				'wp-block-site-title' => 'margin:0 0 0.5em 0;',
				'wp-block-site-tagline' => 'margin:0 0 1em 0;color:#555;',
				'wp-block-navigation' => 'display:block;',
				'wp-block-navigation-item' => 'display:inline-block;margin-right:8px;',
				'wp-block-post-template' => 'list-style-type: none;padding-left:0;',
				'is-layout-flow' => 'display:block;',
				'is-layout-constrained' => 'max-width:100%;margin-left:auto;margin-right:auto;',
				'is-layout-flex' => 'display:block;',
				'is-nowrap' => 'white-space:nowrap;',
				'wp-block-post-template' => 'list-style-type: none',
			);			
		foreach($colors as $index => $color)
			{
				$style_sub['has-'.$index.'-color'] = 'color:'.$color;
				$style_sub['has-'.$index.'-background-color'] = 'padding: 5px 30px 5px 30px;background-color:'.$color;
				$style_sub['has-'.$index.'-border-color'] = 'border-color:'.$color;
			}
			if(!empty($theme_style['gradients']))
			foreach($theme_style['gradients'] as $index => $gradient) 	
			{
				$style_sub['has-'.$index.'-gradient-background'] = 'padding: 5px 30px 5px 30px;background-image:'.$gradient;
			}
			if(!empty($theme_style['font_sizes'])) {
				foreach($theme_style['font_sizes'] as $index => $size) {
					$style_sub['has-'.$index.'-font-size'] = 'font-size:'.$size;
				}
			}

			$custom_style_array = get_rsvpmail_custom_style_array();
			if(!empty($custom_style_array)) {
				foreach($custom_style_array as $class => $style)
					$style_sub[$class] = $style;
			}
			$rsvpmaker_email_base_font = get_option('rsvpmaker_email_base_font');
			if($rsvpmaker_email_base_font)
				$style_sub['wp-block-rsvpmaker-emailbody'] = stripslashes($rsvpmaker_email_base_font);
			else
				$style_sub['wp-block-rsvpmaker-emailbody'] = 'font-size: 20px;';
		}
	return $style_sub;
}

function rsvpmaker_css_to_array($css) {
	$custom_styles = array();
    $css = strtolower(str_replace("\n",'',$css));
	$css = preg_replace('/\s{2,}/',' ',$css);
	preg_match_all('/\.([a-z0-9\-\_]+)\s{0,1}{([^}]+)}/',$css,$matches);
	foreach($matches[1] as $index => $class)
	{
		$style = $matches[2][$index];
		$custom_styles[$class] = $style;
	}
	return $custom_styles;
}

function rsvpmaker_filter_style_substititions ($classarray) {
	global $counter;
	if(!$counter)
		$counter = 1;
	else
		$counter ++;

	$style_sub = rsvpmaker_get_style_substitutions();
	$classes = array();
	if(isset($classarray[1]))
		$classes = preg_split('/\s+/',trim($classarray[1]));

	$style = '';
	$tag = $classarray[0];
	$is_columns = false;
	$is_column = false;
	$layout_classes = array('is-layout-flow','is-layout-constrained','is-layout-flex','is-nowrap');
	foreach($classes as $class) {
		if(empty($class))
			continue;
		if('wp-block-columns' === $class)
			$is_columns = true;
		if('wp-block-column' === $class)
			$is_column = true;
		if(($is_columns || $is_column) && in_array($class,$layout_classes,true))
			continue;
		if(!empty($style_sub[$class])) {
			$style .= $style_sub[$class].'; ';
		}
		if(0 === strpos($class,'has-text-align-')) {
			$align = str_replace('has-text-align-','',$class);
			$style .= 'text-align:'.$align.'; ';
		}
	}

	if($is_columns)
		$style .= 'display:block !important;width:100%;font-size:0;line-height:0;text-align:left;';

	if($is_column)
		$style .= rsvpmaker_email_column_width_style($tag);

	$style = rsvpmaker_email_style_resolve_vars($style);
	if(empty(trim($style)))
		return $tag;
	if( preg_match('/style\s*=\s*"([^"]*)"/i',$tag,$stylematch) ) {
		$merged = trim($style.'; '.$stylematch[1]);
		$merged = preg_replace('/;{2,}/',';',$merged);
		$tag = preg_replace('/style\s*=\s*"[^"]*"/i','style="'.esc_attr($merged).'"',$tag,1);
	}
	elseif( preg_match('/style\s*=\s*\'([^\']*)\'/i',$tag,$stylematch) ) {
		$merged = trim($style.'; '.$stylematch[1]);
		$merged = preg_replace('/;{2,}/',';',$merged);
		$tag = preg_replace('/style\s*=\s*\'[^\']*\'/i','style="'.esc_attr($merged).'"',$tag,1);
	}
	else {
		$tag = preg_replace('/>$/',' style="'.esc_attr(trim($style)).'">',$tag,1);
	}
	return $tag;
}

add_shortcode('json_explorer','rsvpmaker_json_explorer');

function rsvpmaker_json_explorer() {
	$theme_style = rsvpmail_filter_style_json();
	$theme_colors = $theme_style['colors'];
	$json = new WP_Theme_JSON_Resolver();
	$jsondata = (array) $json->get_merged_data('theme');
	$p = array_pop($jsondata);

	return '<h2>Computed</h2><pre>'.var_export(rsvpmail_filter_style_json(),true).'</pre><h2>Test</h2><pre>'.var_export($p['settings']['color']['gradients']['default'],true).'</pre>';
}

function rsvpmail_filter_style_json() {
	$json = new WP_Theme_JSON_Resolver();
	$jsondata = (array) $json->get_merged_data('theme');
	$merged = array_pop($jsondata);
	$settings = isset($merged['settings']) ? $merged['settings'] : array();

	$theme_style = array(
		'colors' => array(),
		'gradients' => array(),
		'font_sizes' => array(),
		'spacing_sizes' => array(),
		'vars' => array(),
	);

	$color_settings = isset($settings['color']) ? $settings['color'] : array();
	$palettes = array();
	if(isset($color_settings['palette']) && is_array($color_settings['palette']))
		$palettes = $color_settings['palette'];
	foreach($palettes as $scope => $items) {
		if(!is_array($items))
			continue;
		foreach($items as $item) {
			if(!empty($item['slug']) && !empty($item['color'])) {
				$theme_style['colors'][$item['slug']] = $item['color'];
				$theme_style['vars']['--wp--preset--color--'.$item['slug']] = $item['color'];
			}
		}
	}

	if(isset($color_settings['gradients']) && is_array($color_settings['gradients'])) {
		foreach($color_settings['gradients'] as $scope => $items) {
			if(!is_array($items))
				continue;
			foreach($items as $item) {
				if(!empty($item['slug']) && !empty($item['gradient'])) {
					$theme_style['gradients'][$item['slug']] = $item['gradient'];
					$theme_style['vars']['--wp--preset--gradient--'.$item['slug']] = $item['gradient'];
				}
			}
		}
	}

	$typography = isset($settings['typography']) ? $settings['typography'] : array();
	if(isset($typography['fontSizes']) && is_array($typography['fontSizes'])) {
		foreach($typography['fontSizes'] as $scope => $items) {
			if(!is_array($items))
				continue;
			foreach($items as $item) {
				if(!empty($item['slug']) && !empty($item['size'])) {
					$theme_style['font_sizes'][$item['slug']] = $item['size'];
					$theme_style['vars']['--wp--preset--font-size--'.$item['slug']] = $item['size'];
				}
			}
		}
	}

	$spacing = isset($settings['spacing']) ? $settings['spacing'] : array();
	if(isset($spacing['spacingSizes']) && is_array($spacing['spacingSizes'])) {
		foreach($spacing['spacingSizes'] as $scope => $items) {
			if(!is_array($items))
				continue;
			foreach($items as $item) {
				if(!empty($item['slug']) && !empty($item['size'])) {
					$theme_style['spacing_sizes'][$item['slug']] = $item['size'];
					$theme_style['vars']['--wp--preset--spacing--'.$item['slug']] = $item['size'];
				}
			}
		}
	}

	return $theme_style;
}

function rsvpmaker_email_style_resolve_vars($style) {
	if(empty($style))
		return $style;
	$theme_style = rsvpmail_filter_style_json();
	$vars = isset($theme_style['vars']) && is_array($theme_style['vars']) ? $theme_style['vars'] : array();
	if(empty($vars))
		return $style;
	$style = preg_replace_callback('/var\(\s*(--wp--preset--[a-z\-]+--[a-z0-9\-]+)\s*(?:,\s*([^\)]+))?\)/i', function($m) use ($vars) {
		$key = strtolower(trim($m[1]));
		if(isset($vars[$key]))
			return $vars[$key];
		if(!empty($m[2]))
			return trim($m[2]);
		return '';
	}, $style);
	return preg_replace('/\s{2,}/',' ',$style);
}

function rsvpmaker_email_merge_style_attr($tag, $style) {
	$style = trim($style);
	if(empty($style))
		return $tag;
	if( preg_match('/style\s*=\s*"([^"]*)"/i',$tag,$stylematch) ) {
		$merged = trim($style.'; '.$stylematch[1]);
		$merged = preg_replace('/;{2,}/',';',$merged);
		return preg_replace('/style\s*=\s*"[^"]*"/i','style="'.esc_attr($merged).'"',$tag,1);
	}
	if( preg_match('/style\s*=\s*\'([^\']*)\'/i',$tag,$stylematch) ) {
		$merged = trim($style.'; '.$stylematch[1]);
		$merged = preg_replace('/;{2,}/',';',$merged);
		return preg_replace('/style\s*=\s*\'[^\']*\'/i','style="'.esc_attr($merged).'"',$tag,1);
	}
	if(strpos($tag,'/') !== false)
		return preg_replace('/\/>$/',' style="'.esc_attr(trim($style)).'" />',$tag,1);
	return preg_replace('/>$/',' style="'.esc_attr(trim($style)).'">',$tag,1);
}

function rsvpmaker_email_get_style_attr($tag) {
	if( preg_match('/style\s*=\s*"([^"]*)"/i',$tag,$m) )
		return $m[1];
	if( preg_match('/style\s*=\s*\'([^\']*)\'/i',$tag,$m) )
		return $m[1];
	return '';
}

function rsvpmaker_email_extract_column_basis($style) {
	$style = (string) $style;
	$pairs = preg_split('/\s*;\s*/', trim($style), -1, PREG_SPLIT_NO_EMPTY);
	if(!is_array($pairs) || empty($pairs))
		return null;
	$props = array();
	foreach($pairs as $pair) {
		$parts = explode(':', $pair, 2);
		if(count($parts) < 2)
			continue;
		$key = strtolower(trim($parts[0]));
		$val = trim($parts[1]);
		if('' === $key || '' === $val)
			continue;
		$props[$key] = $val;
	}

	if(!empty($props['flex-basis'])) {
		if(preg_match('/^([0-9]+(?:\.[0-9]+)?)px(?:\s*!important)?$/i',$props['flex-basis'],$m))
			return array('unit' => 'px', 'value' => (float) $m[1]);
		if(preg_match('/^([0-9]+(?:\.[0-9]+)?)%(?:\s*!important)?$/i',$props['flex-basis'],$m))
			return array('unit' => '%', 'value' => (float) $m[1]);
	}

	if(!empty($props['width'])) {
		if(preg_match('/^([0-9]+(?:\.[0-9]+)?)px(?:\s*!important)?$/i',$props['width'],$m))
			return array('unit' => 'px', 'value' => (float) $m[1]);
		if(preg_match('/^([0-9]+(?:\.[0-9]+)?)%(?:\s*!important)?$/i',$props['width'],$m))
			return array('unit' => '%', 'value' => (float) $m[1]);
	}
	return null;
}

function rsvpmaker_email_media_text_column_px($container_style, $media_style, $content_style, $container = 566) {
	$media_px = null;
	$content_px = null;
	$media_basis = rsvpmaker_email_extract_column_basis($media_style);
	$content_basis = rsvpmaker_email_extract_column_basis($content_style);

	if(is_array($media_basis) && isset($media_basis['unit']) && isset($media_basis['value'])) {
		if('%' === $media_basis['unit'])
			$media_px = (float) (($container * $media_basis['value']) / 100);
		elseif('px' === $media_basis['unit'])
			$media_px = (float) $media_basis['value'];
	}

	if(is_array($content_basis) && isset($content_basis['unit']) && isset($content_basis['value'])) {
		if('%' === $content_basis['unit'])
			$content_px = (float) (($container * $content_basis['value']) / 100);
		elseif('px' === $content_basis['unit'])
			$content_px = (float) $content_basis['value'];
	}

	if(null !== $media_px && null === $content_px)
		$content_px = (float) $container - $media_px;
	elseif(null !== $content_px && null === $media_px)
		$media_px = (float) $container - $content_px;

	if(null === $media_px || null === $content_px) {
		if(preg_match('/grid-template-columns\s*:\s*([^;]+)/i', (string) $container_style, $grid_match)) {
			$grid_value = strtolower(trim($grid_match[1]));
			preg_match_all('/([0-9]+(?:\.[0-9]+)?)\s*(fr|%|px)/i', $grid_value, $track_matches, PREG_SET_ORDER);
			if(is_array($track_matches) && count($track_matches) >= 2) {
				$first = $track_matches[0];
				$second = $track_matches[1];
				$unit = strtolower($first[2]);
				if($unit === strtolower($second[2])) {
					$a = (float) $first[1];
					$b = (float) $second[1];
					$sum = $a + $b;
					if($sum > 0) {
						if('%' === $unit || 'fr' === $unit) {
							$media_px = ($container * $a) / $sum;
							$content_px = ($container * $b) / $sum;
						}
						elseif('px' === $unit) {
							$media_px = $a;
							$content_px = $b;
						}
					}
				}
			}
		}
	}

	if(null === $media_px)
		$media_px = (float) ($container / 2);

	$min = ($container < 180) ? (int) floor($container / 2) : 90;
	$media = (int) round($media_px);
	if($media < $min)
		$media = $min;
	if($media > ($container - $min))
		$media = (int) ($container - $min);
	$content = (int) ($container - $media);

	return array($media, $content);
}

function rsvpmaker_email_clamp_column_width($px, $container = 566) {
	$px = (int) round($px);
	if($px < 90)
		$px = 90;
	if($px > $container)
		$px = $container;
	return $px;
}

function rsvpmaker_email_column_width_style($tag) {
	$base = rsvpmaker_email_get_style_attr($tag);
	$basis = rsvpmaker_email_extract_column_basis($base);
	$container = 566;
	$px = null;
	if(is_array($basis) && isset($basis['unit']) && isset($basis['value'])) {
		if('%' === $basis['unit'])
			$px = (int) round(($container * $basis['value']) / 100);
		elseif('px' === $basis['unit'])
			$px = (int) round($basis['value']);
	}
	if(null === $px)
		return 'display:inline-block;vertical-align:top;box-sizing:border-box;padding:5px 6px;width:100%;font-size:initial;line-height:normal;text-align:left;';
	$px = rsvpmaker_email_clamp_column_width($px, $container);
	return sprintf('display:inline-block;vertical-align:top;box-sizing:border-box;padding:5px 6px;width:100%%;max-width:%dpx;font-size:initial;line-height:normal;text-align:left;',$px);
}

function rsvpmaker_email_merge_style_string($existing, $append) {
	$existing = trim((string) $existing);
	$append = trim((string) $append);
	if(empty($append))
		return $existing;
	if(empty($existing))
		return preg_replace('/;{2,}/',';',$append);
	return preg_replace('/;{2,}/',';',$existing.'; '.$append);
}

function rsvpmaker_email_strip_style_properties($style, $properties = array()) {
	$style = trim((string) $style);
	if('' === $style || empty($properties) || !is_array($properties))
		return $style;

	$properties = array_map('strtolower', $properties);
	$pairs = preg_split('/\s*;\s*/', $style, -1, PREG_SPLIT_NO_EMPTY);
	if(!is_array($pairs) || empty($pairs))
		return $style;

	$kept = array();
	foreach($pairs as $pair) {
		$parts = explode(':', $pair, 2);
		if(count($parts) < 2)
			continue;
		$key = strtolower(trim($parts[0]));
		$val = trim($parts[1]);
		if('' === $key || '' === $val)
			continue;
		if(in_array($key, $properties, true))
			continue;
		$kept[] = $key.':'.$val;
	}

	return preg_replace('/;{2,}/',';',implode('; ',$kept));
}

function rsvpmaker_email_apply_column_layout($content, $container = 566) {
	if(
		strpos($content,'wp-block-columns') === false
		&& strpos($content,'is-layout-flex') === false
		&& strpos($content,'wp-block-media-text') === false
		&& strpos($content,'wp-block-cover') === false
	)
		return $content;

	$previous_errors = libxml_use_internal_errors(true);
	$dom = new DOMDocument();
	$loaded = $dom->loadHTML('<?xml encoding="utf-8" ?><div id="rsvpmail-root">'.$content.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
	if(!$loaded) {
		libxml_clear_errors();
		libxml_use_internal_errors($previous_errors);
		return $content;
	}

	$xpath = new DOMXPath($dom);
	$columns_nodes = $xpath->query('//*[@class and contains(concat(" ", normalize-space(@class), " "), " wp-block-columns ")]');
	if($columns_nodes instanceof DOMNodeList) {
		foreach($columns_nodes as $columns_node) {
			if(!($columns_node instanceof DOMElement))
				continue;
			$col_nodes = $xpath->query('./*[contains(concat(" ", normalize-space(@class), " "), " wp-block-column ")]', $columns_node);
			$count = ($col_nodes instanceof DOMNodeList) ? $col_nodes->length : 0;
			if($count < 1)
				continue;

			$container_style = 'display:block !important;width:100%;font-size:0;line-height:0;text-align:left;';
			$columns_style = rsvpmaker_email_strip_style_properties($columns_node->getAttribute('style'), array('display','width','max-width','min-width','font-size','line-height','text-align','padding','margin','box-sizing','flex','flex-basis','flex-grow','flex-shrink','vertical-align'));
			$columns_node->setAttribute('style', rsvpmaker_email_merge_style_string($columns_style, $container_style));

			$default_px = (int) floor($container / $count);
			$default_px = rsvpmaker_email_clamp_column_width($default_px, $container);

			foreach($col_nodes as $col_node) {
				if(!($col_node instanceof DOMElement))
					continue;
				$current_style = $col_node->getAttribute('style');
				$basis = rsvpmaker_email_extract_column_basis($current_style);
				$px = $default_px;
				if(is_array($basis) && isset($basis['unit']) && isset($basis['value'])) {
					if('%' === $basis['unit'])
						$px = (int) round(($container * $basis['value']) / 100);
					elseif('px' === $basis['unit'])
						$px = (int) round($basis['value']);
				}
				$px = rsvpmaker_email_clamp_column_width($px, $container);

				$vertical_align = 'top';
				$class_attr = ' '.trim($col_node->getAttribute('class')).' ';
				if(strpos($class_attr,' is-vertically-aligned-center ') !== false)
					$vertical_align = 'middle';
				elseif(strpos($class_attr,' is-vertically-aligned-bottom ') !== false)
					$vertical_align = 'bottom';

				$col_style = sprintf('display:inline-block;vertical-align:%s;box-sizing:border-box;padding:5px 6px;width:100%%;max-width:%dpx;font-size:initial;line-height:normal;text-align:left;',$vertical_align,$px);
				$current_style = rsvpmaker_email_strip_style_properties($current_style, array('display','width','max-width','min-width','font-size','line-height','text-align','padding','margin','box-sizing','flex','flex-basis','flex-grow','flex-shrink','vertical-align'));
				$col_node->setAttribute('style', rsvpmaker_email_merge_style_string($current_style, $col_style));
			}
		}
	}

	$media_text_nodes = $xpath->query('//*[@class and contains(concat(" ", normalize-space(@class), " "), " wp-block-media-text ")]');
	if($media_text_nodes instanceof DOMNodeList) {
		foreach($media_text_nodes as $media_text_node) {
			if(!($media_text_node instanceof DOMElement))
				continue;

			$mt_class = ' '.trim($media_text_node->getAttribute('class')).' ';
			$media_text_style_raw = (string) $media_text_node->getAttribute('style');
			$media_text_style = rsvpmaker_email_strip_style_properties($media_text_node->getAttribute('style'), array('display','width','max-width','min-width','box-sizing','padding','margin','font-size','line-height','text-align','white-space','grid-template-columns','grid-template-rows','align-items','column-gap','row-gap','gap'));
			$media_text_style = rsvpmaker_email_merge_style_string($media_text_style, 'display:block !important;width:100%;max-width:100%;box-sizing:border-box;font-size:0;line-height:0;text-align:left;white-space:normal;');
			$media_text_node->setAttribute('style', $media_text_style);

			$media_nodes = $xpath->query('./*[contains(concat(" ", normalize-space(@class), " "), " wp-block-media-text__media ")]', $media_text_node);
			$content_nodes = $xpath->query('./*[contains(concat(" ", normalize-space(@class), " "), " wp-block-media-text__content ")]', $media_text_node);
			if(!($media_nodes instanceof DOMNodeList) || !($content_nodes instanceof DOMNodeList) || $media_nodes->length < 1 || $content_nodes->length < 1)
				continue;

			$media_node = $media_nodes->item(0);
			$content_node = $content_nodes->item(0);
			if(!($media_node instanceof DOMElement) || !($content_node instanceof DOMElement))
				continue;

			if(strpos($mt_class,' has-media-on-the-right ') !== false) {
				$media_text_node->appendChild($media_node);
			}

			$current_media_style = (string) $media_node->getAttribute('style');
			$current_content_style = (string) $content_node->getAttribute('style');
			list($media_px, $content_px) = rsvpmaker_email_media_text_column_px($media_text_style_raw, $current_media_style, $current_content_style, $container);

			$media_style = rsvpmaker_email_strip_style_properties($media_node->getAttribute('style'), array('display','width','max-width','min-width','box-sizing','padding','margin','font-size','line-height','vertical-align','grid-column','grid-row','align-self'));
			$media_style = rsvpmaker_email_merge_style_string($media_style, sprintf('display:inline-block;vertical-align:top;box-sizing:border-box;padding:5px 6px;width:100%%;max-width:%dpx;font-size:initial;line-height:normal;text-align:left;',$media_px));
			$media_node->setAttribute('style', $media_style);

			$content_style = rsvpmaker_email_strip_style_properties($content_node->getAttribute('style'), array('display','width','max-width','min-width','box-sizing','padding','margin','font-size','line-height','vertical-align','grid-column','grid-row','align-self'));
			$content_style = rsvpmaker_email_merge_style_string($content_style, sprintf('display:inline-block;vertical-align:top;box-sizing:border-box;padding:5px 6px;width:100%%;max-width:%dpx;font-size:initial;line-height:normal;text-align:left;',$content_px));
			$content_node->setAttribute('style', $content_style);
		}
	}

	$flex_group_nodes = $xpath->query('//*[@class and contains(concat(" ", normalize-space(@class), " "), " wp-block-group ") and contains(concat(" ", normalize-space(@class), " "), " is-layout-flex ")]');
	if($flex_group_nodes instanceof DOMNodeList) {
		foreach($flex_group_nodes as $flex_group_node) {
			if(!($flex_group_node instanceof DOMElement))
				continue;
			$class_attr = ' '.trim($flex_group_node->getAttribute('class')).' ';
			$text_align = 'left';
			if(strpos($class_attr,' is-content-justification-center ') !== false)
				$text_align = 'center';
			elseif(strpos($class_attr,' is-content-justification-right ') !== false)
				$text_align = 'right';
			$white_space = (strpos($class_attr,' is-nowrap ') !== false) ? 'nowrap' : 'normal';

			$group_style = rsvpmaker_email_strip_style_properties($flex_group_node->getAttribute('style'), array('display','font-size','line-height','text-align','white-space','box-sizing'));
			$group_style = rsvpmaker_email_merge_style_string($group_style, 'display:block !important;width:100%;box-sizing:border-box;font-size:0;line-height:0;text-align:'.$text_align.';white-space:'.$white_space.';');
			$flex_group_node->setAttribute('style', $group_style);

			$child_nodes = $xpath->query('./*', $flex_group_node);
			if(!($child_nodes instanceof DOMNodeList) || $child_nodes->length < 1)
				continue;
			$child_count = $child_nodes->length;
			$child_index = 0;

			foreach($child_nodes as $child_node) {
				if(!($child_node instanceof DOMElement))
					continue;
				$child_style = rsvpmaker_email_strip_style_properties($child_node->getAttribute('style'), array('display','vertical-align','box-sizing','white-space','margin-right','font-size','line-height'));
				$margin_right = ($child_index < ($child_count - 1)) ? '12px' : '0';
				$child_style = rsvpmaker_email_merge_style_string($child_style, 'display:inline-block;vertical-align:top;box-sizing:border-box;white-space:normal;font-size:initial;line-height:normal;margin-right:'.$margin_right.';');
				$child_node->setAttribute('style', $child_style);
				$child_index++;
			}
		}
	}

	$cover_nodes = $xpath->query('//*[@class and contains(concat(" ", normalize-space(@class), " "), " wp-block-cover ")]');
	if($cover_nodes instanceof DOMNodeList) {
		foreach($cover_nodes as $cover_node) {
			if(!($cover_node instanceof DOMElement))
				continue;

			$cover_style = (string) $cover_node->getAttribute('style');
			$bg_url = '';
			if(preg_match('/background-image\s*:\s*url\((?:"|\')?([^"\')]+)(?:"|\')?\)/i', $cover_style, $bgmatch))
				$bg_url = trim($bgmatch[1]);

			$cover_style = rsvpmaker_email_strip_style_properties($cover_style, array('display','width','max-width','min-width','box-sizing','background','background-image','background-size','background-position','background-repeat','padding'));
			$cover_style = rsvpmaker_email_merge_style_string($cover_style, 'display:block;width:100%;max-width:100%;box-sizing:border-box;padding:0;text-align:left;');
			$cover_node->setAttribute('style', $cover_style);

			$overlay_nodes = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-cover__background ")]', $cover_node);
			if($overlay_nodes instanceof DOMNodeList) {
				foreach($overlay_nodes as $overlay_node) {
					if(!($overlay_node instanceof DOMElement))
						continue;
					$overlay_style = rsvpmaker_email_strip_style_properties($overlay_node->getAttribute('style'), array('display','position','inset','opacity'));
					$overlay_style = rsvpmaker_email_merge_style_string($overlay_style, 'display:none;');
					$overlay_node->setAttribute('style', $overlay_style);
				}
			}

			$cover_image_nodes = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-cover__image-background ")]', $cover_node);
			$has_cover_image = false;
			if($cover_image_nodes instanceof DOMNodeList) {
				foreach($cover_image_nodes as $cover_image_node) {
					if(!($cover_image_node instanceof DOMElement))
						continue;
					$has_cover_image = true;
					$image_style = rsvpmaker_email_strip_style_properties($cover_image_node->getAttribute('style'), array('position','inset','width','height','object-fit','display','margin','max-width'));
					$image_style = rsvpmaker_email_merge_style_string($image_style, 'display:block;width:100%;max-width:100%;height:auto;object-fit:contain;border:0;margin:0 0 10px 0;');
					$cover_image_node->setAttribute('style', $image_style);
				}
			}

			if(!$has_cover_image && !empty($bg_url)) {
				$img = $dom->createElement('img');
				$img->setAttribute('src', esc_url_raw($bg_url));
				$img->setAttribute('alt', '');
				$img->setAttribute('style', 'display:block;width:100%;max-width:100%;height:auto;border:0;margin:0 0 10px 0;');
				if($cover_node->firstChild)
					$cover_node->insertBefore($img, $cover_node->firstChild);
				else
					$cover_node->appendChild($img);
			}

			$inner_nodes = $xpath->query('./*[contains(concat(" ", normalize-space(@class), " "), " wp-block-cover__inner-container ")]', $cover_node);
			if($inner_nodes instanceof DOMNodeList) {
				foreach($inner_nodes as $inner_node) {
					if(!($inner_node instanceof DOMElement))
						continue;
					$inner_style = rsvpmaker_email_strip_style_properties($inner_node->getAttribute('style'), array('width','max-width','box-sizing','padding','position','z-index','color','background','background-color','background-image','background-size','background-position','background-repeat'));
					$inner_style = rsvpmaker_email_merge_style_string($inner_style, 'display:block;width:100%;max-width:100%;box-sizing:border-box;padding:20px 15px;');
					$inner_node->setAttribute('style', $inner_style);

					$inner_styled_nodes = $xpath->query('.//*[@style]', $inner_node);
					if($inner_styled_nodes instanceof DOMNodeList) {
						foreach($inner_styled_nodes as $inner_styled_node) {
							if(!($inner_styled_node instanceof DOMElement))
								continue;
							$stripped = rsvpmaker_email_strip_style_properties($inner_styled_node->getAttribute('style'), array('color','background','background-color','background-image','background-size','background-position','background-repeat'));
							$inner_styled_node->setAttribute('style', $stripped);
						}
					}
				}
			}
		}
	}

	$root = $dom->getElementById('rsvpmail-root');
	if(!$root) {
		libxml_clear_errors();
		libxml_use_internal_errors($previous_errors);
		return $content;
	}

	$out = '';
	foreach($root->childNodes as $child) {
		$out .= $dom->saveHTML($child);
	}

	libxml_clear_errors();
	libxml_use_internal_errors($previous_errors);
	return $out;
}

function rsvpmail_filter_style($content) {
	$content = preg_replace('/<style.+<\/style>/is','',$content);
	$content = preg_replace('/<script.+<\/script>/is','',$content);
	$content = preg_replace('/<span class="screen-reader-text"[^<]+<\/span>/is','',$content);
	$content = preg_replace('/\s(width|height)="[^"]*"/i','',$content);
	$content = preg_replace_callback('/<img\b([^>]*)>/i',function ($match) {
		$tag = '<img'.$match[1].'>';
		$tag = rsvpmaker_email_merge_style_attr($tag,'object-fit:contain;max-width:100%;height:auto;border:0;display:block;margin-left:auto;margin-right:auto;');
		return str_replace('cover','contain',$tag);
	},
	$content);
	$content = preg_replace_callback('/<figcaption\b[^>]*>/i',function($m){
		return rsvpmaker_email_merge_style_attr($m[0],'text-align:center;font-style:italic;');
	},$content);
	$content = preg_replace_callback('/<table\b[^>]*>/i',function($m){
		return rsvpmaker_email_merge_style_attr($m[0],'width:100%;max-width:100%;border-collapse:collapse;table-layout:fixed;');
	},$content);
	$content = preg_replace_callback('/<td\b[^>]*>/i',function($m){
		return rsvpmaker_email_merge_style_attr($m[0],'border:thin solid #000;vertical-align:top;word-break:break-word;');
	},$content);
	$content = preg_replace_callback('/<th\b[^>]*>/i',function($m){
		return rsvpmaker_email_merge_style_attr($m[0],'border:thin solid #000;vertical-align:top;text-align:left;');
	},$content);
	$content = preg_replace_callback('/style\s*=\s*"([^"]*)"/i',function($m){
		$style = rsvpmaker_email_style_resolve_vars($m[1]);
		$style = preg_replace('/;{2,}/',';',$style);
		return 'style="'.esc_attr($style).'"';
	},$content);
	$rsvpmaker_custom_email_tag_styles = get_option('rsvpmaker_custom_email_tag_styles');
	if(is_array($rsvpmaker_custom_email_tag_styles)) {
		foreach($rsvpmaker_custom_email_tag_styles as $tag => $style) {
			if(!empty($style))
			$content = preg_replace_callback('/\<('.$tag.')[^>]*>/','rsvpmaker_tag_style_substitutions',$content);
		}
	}
	$content = preg_replace_callback('/<[a-z]+[^>]*class="([^"]+)"[^>]*>/i','rsvpmaker_filter_style_substititions',$content);
	$content = preg_replace_callback('/<[a-z]+[^>]*class=\'([^\']+)\'[^>]*>/i','rsvpmaker_filter_style_substititions',$content);
	$content = rsvpmaker_email_apply_column_layout($content, 566);
	$content = preg_replace('/;{2,10}/',';',$content);
	return $content;	
}

function rsvpmaker_tag_style_substitutions($atts) {
	$rsvpmaker_custom_email_tag_styles = get_option('rsvpmaker_custom_email_tag_styles');
	if(!is_array($rsvpmaker_custom_email_tag_styles))
		$rsvpmaker_custom_email_tag_styles = array();
	$rsvpmaker_custom_email_tag_styles = apply_filters('rsvpmaker_custom_email_tag_styles',$rsvpmaker_custom_email_tag_styles);
	$tag = $atts[1];
	$style = '';
	if(is_array($rsvpmaker_custom_email_tag_styles) && !empty($rsvpmaker_custom_email_tag_styles[$tag]) )
		$style .= $rsvpmaker_custom_email_tag_styles[$tag];
	$style = str_replace(';;','',$style);
    if(strpos($atts[0],'style='))
        $atts[0] = preg_replace('/style="[^"]+/',"$0; $style",$atts[0]);
    else
        $atts[0] = str_replace('>',' style="'.$style.'">',$atts[0]);
    return $atts[0];
}
function get_rsvpmailer_tx_block_template( $edit = false ) {
	$content = get_option('rsvpmailer_tx_block_template');
	$post_id = 0;
	if(is_numeric($content)) {
		$post_id = $content;
		$post = get_post($post_id);
		if($post)
			$content = $post->post_content;
		else
			$content = 0;
	}
	elseif(empty($content)) {
		$content = '<!-- wp:rsvpmaker/emailbody -->
<div class="wp-block-rsvpmaker-emailbody" style="background-color:#efefef;color:#000;padding:5px"><!-- wp:rsvpmaker/emailcontent {"backgroundColor":"#ffffff"} -->
<div class="wp-block-rsvpmaker-emailcontent" style="background-color:#ffffff;color:#000;padding:5px;margin-left:auto;margin-right:auto;max-width:600px;border:thin solid gray;min-height:20px;margin-bottom:5px"><!-- wp:rsvpmaker/placeholder {"text":"Dynamic email content will be inserted above. Text entered in the placeholder block is only visibile to editors and will not appear in the final email."} /--></div>
<!-- /wp:rsvpmaker/emailcontent -->

<!-- wp:rsvpmaker/emailcontent -->
<div class="wp-block-rsvpmaker-emailcontent" style="background-color:#efefef;color:#000;padding:5px;margin-left:auto;margin-right:auto;max-width:600px;border:thin solid gray;min-height:20px;margin-bottom:5px"><!-- wp:paragraph -->
<p>*|LIST:DESCRIPTION|*</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a href="*|UNSUB|*">Unsubscribe</a> *|EMAIL|* from this list <span>*|UNSUB|*</span>
				<br><strong>*|LIST:COMPANY|*</strong><br>*|LIST:ADDRESS|*<br><em>Copyright (C) *|CURRENT_YEAR|* *|LIST:COMPANY|* All rights reserved.</em><br>*|REWARDS|*</p>
<!-- /wp:paragraph --></div>
<!-- /wp:rsvpmaker/emailcontent --></div>
<!-- /wp:rsvpmaker/emailbody -->';
		$post['post_title'] = 'Transactional Email Template';
		$post['post_type'] = 'rsvpemail';
		$post['post_status'] = 'publish';
		$post['post_content'] = $content;
		$post_id = wp_insert_post($post);
		update_option('rsvpmailer_tx_block_template', $post_id);
	}
	if($edit)
		$content = sprintf('<p><a href="%s">Edit</a></p>',esc_url(admin_url("post.php?post=$post_id&action=edit"))).$content;
	return $content;
}
function get_rsvpmailer_default_block_template($edit = false) {
	if(isset($_GET['template']))
		$content = intval($_GET['template']);
	else
		$content = get_option('rsvpmailer_default_block_template');
	$post_id = 0;
	if(is_numeric($content)) {
		$post_id = $content;
		$post = get_post($post_id);
		if($post)
			$content = $post->post_content;
		else {
			$content = 0;
		}
	}
	//if not set or failed to retrieve
	if(empty($content)) {
		$content = '<!-- wp:rsvpmaker/emailbody -->
<div class="wp-block-rsvpmaker-emailbody" style="background-color:#efefef;color:#000;padding:5px"><!-- wp:rsvpmaker/emailcontent {"backgroundColor":"#ffffff"} -->
<div class="wp-block-rsvpmaker-emailcontent" style="background-color:#ffffff;color:#000;padding:5px;margin-left:auto;margin-right:auto;max-width:600px;border:thin solid gray;min-height:20px;margin-bottom:5px">
<!-- wp:paragraph {"placeholder":"Add email content here"} --><p></p><!-- /wp:paragraph -->
<!-- wp:rsvpmaker/placeholder {"text":"Dynamic email content will be inserted above. Text entered in the placeholder block is only visibile to editors and will not appear in the final email."} /--></div>
<!-- /wp:rsvpmaker/emailcontent -->

<!-- wp:rsvpmaker/emailcontent -->
<div class="wp-block-rsvpmaker-emailcontent" style="background-color:#efefef;color:#000;padding:5px;margin-left:auto;margin-right:auto;max-width:600px;border:thin solid gray;min-height:20px;margin-bottom:5px"><!-- wp:paragraph -->
<p>*|LIST:DESCRIPTION|*</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a href="*|UNSUB|*">Unsubscribe</a> *|EMAIL|* from this list <span>*|UNSUB|*</span>
				<br>*|LIST:COMPANY|*<br>*|LIST:ADDRESS|*<br><em>Copyright (C) *|CURRENT_YEAR|* *|LIST:COMPANY|* All rights reserved.</em><br>*|REWARDS|*</p>
<!-- /wp:paragraph --></div>
<!-- /wp:rsvpmaker/emailcontent --></div>
<!-- /wp:rsvpmaker/emailbody -->';
		$new['post_title'] = 'Default Email Template';
		$new['post_type'] = 'rsvpemail';
		$new['post_status'] = 'publish';
		$new['post_content'] = $content;
		$post_id = wp_insert_post($new);
		update_option('rsvpmailer_default_block_template', $post_id);
	}

	if($edit)
		$content = sprintf('<p><a href="%s">Edit</a></p>',esc_url(admin_url("post.php?post=$post_id&action=edit"))).$content;
	return $content;
}

function rsvpmaker_guest_list_table() {
	global $wpdb;
	$guest_table = $wpdb->prefix.'rsvpmaker_guest_email';
	$guest_meta_table = $guest_table.'_meta';
	$version = 7;
	$ver = (int) get_option('rsvpmaker_guest_email_table');
	if($ver < $version)
	{
		update_option('rsvpmaker_guest_email_table',$version);
		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
		$sql = "CREATE TABLE `$guest_table` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`email` varchar(255) DEFAULT '',
			`first_name` varchar(255) DEFAULT '',
			`last_name` varchar(255) DEFAULT '',
			`active` smallint(6) DEFAULT 1,
			`timestamp` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (`id`),
			KEY `email` (`email`)
		  ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";

		  dbDelta($sql);

		$sql = "CREATE TABLE `$guest_meta_table` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`guest_id` int(11) NOT NULL,
			`meta_key` varchar(255) NOT NULL,
			`meta_value` text NULL,
			PRIMARY KEY (`id`),
			KEY `guest_id` (`guest_id`)
		  ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";
		  //CONSTRAINT `".$speech_history_table."_ibfk_1` FOREIGN KEY (`history_id`) REFERENCES `$history_table` (`id`) ON DELETE CASCADE
		  dbDelta($sql);
		}
	return $guest_table;
}	

function rsvpmaker_guestlist_nextprev($start) {
	global $wpdb;
	$table = rsvpmaker_guest_list_table();
	$table_meta = $table.'_meta';
	$count = $wpdb->get_var($wpdb->prepare("SELECT count(*) FROM %i",$table));
	if($count < 500)
		return '';
	$next = ($count > $start + 500) ? sprintf('<a href="%s">Next</a>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list&start='.($start + 500)))) : '';
	for($i = 500; $i <= $count; $i += 500) {
		$next .= ' | '.sprintf('<a href="%s">%d</a>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list&start='.($i))),$i);
	}
	$previous = ($start) ? sprintf('<a href="%s">Previous</a>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list&start='.($start - 500)))) : '';
	return $previous.' '.$next.' showing up to 500 at a time';
}

add_action('admin_init','rsvpmail_csv_export');
function rsvpmail_csv_export() {

	if ( ! isset( $_GET['rsvpmail_csv'] ) ) {
		return;
	}

	if ( ! wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION )) { 
		die( 'Security error' );
	}

	global $wpdb;
	$fields  = array('email','first_name','last_name','active','segments');

	header( 'Content-Type: text/csv' );

	header( 'Content-Disposition: attachment;filename="' . str_replace('.','-',$_SERVER['SERVER_NAME']) . '-' . date( 'Y-m-d-H-i' ) . '.csv"' );

	header( 'Cache-Control: max-age=0' );

	$out = fopen( 'php://output', 'w' );

	fputcsv( $out, $fields );

	$table = rsvpmaker_guest_list_table();
	$table_meta = $table.'_meta';


	$results = $wpdb->get_results( $wpdb->prepare("SELECT email,first_name,last_name,active, meta_value as segment, meta_key FROM %i t LEFT JOIN %i meta ON t.id = meta.guest_id ORDER BY email",$table,$table_meta), ARRAY_A );
	foreach($results as $row) {
		$meta_key = array_pop($row);
		if($meta_key != 'segment')
			$row[4] = '';
		fputcsv( $out, $row );
	}

	fclose( $out );

	exit();

} // end rsvpmail_csv_export

function get_rsvpmaker_guest_list($start = 0, $limit = false, $active = 1, $search = '') {
	global $wpdb;
    $params = array();
	$table = rsvpmaker_guest_list_table();
    $params[] = $table;
    $params[] = $table.'_meta';
    $params[] = $wpdb->prefix . "rsvpmailer_blocked";

    // build prepared WHERE clauses and params
    $where_clauses = array();

    if ( $active ) {
        $where_clauses[] = 't.active = %d';
        $params[] = 1;
    }

    if ( ! empty( $search ) ) {
        $like = '%' . $wpdb->esc_like( $search ) . '%';
        $where_clauses[] = '( t.email LIKE %s OR t.first_name LIKE %s OR t.last_name LIKE %s )';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    // always filter out blocked emails
    $where_clauses[] = 'b.email IS NULL';
    $where_sql = ' WHERE ' . implode( ' AND ', $where_clauses );

    $sql = "
        SELECT t.*, t.email AS user_email, m.meta_value AS segment
        FROM %i AS t
        LEFT JOIN %i AS m ON t.id = m.guest_id
        LEFT JOIN %i AS b ON t.email = b.email
        {$where_sql}
        ORDER BY t.email
    ";

	if($limit) {
		$start = intval($start);
		$limit = intval($limit);
		$sql .= " LIMIT %d, %d";
		$params[] = $start;
		$params[] = $limit;
	}
	$results = $wpdb->get_results($wpdb->prepare( $sql, $params ));
	foreach($results as $row) {
		if(empty($returnarray[$row->email]))
			$returnarray[$row->email] = $row;
		else
			$returnarray[$row->email]->segment .= ', '.$row->segment;
	}
	return empty($returnarray) ? [] : $returnarray;
}

function get_rsvpmaker_email_segment($segment, $active = true) {
	global $wpdb;
	$table = rsvpmaker_guest_list_table();
	$table_meta = $table.'_meta';
	if($active)
		$sql = $wpdb->prepare("SELECT %i.*, email as user_email, meta_value as segment, %i.id as segment_id FROM %i LEFT JOIN %i ON %i.id = %i.guest_id WHERE active=%d AND meta_value=%s ORDER BY last_name, first_name", $table, $table_meta, $table, $table_meta, $table, $table_meta, 1, $segment);
	else
		$sql = $wpdb->prepare("SELECT %i.*, email as user_email, meta_value as segment, %i.id as segment_id FROM %i LEFT JOIN %i ON %i.id = %i.guest_id WHERE meta_value=%s ORDER BY last_name, first_name", $table, $table_meta, $table, $table_meta, $table, $table_meta, $segment);
	return $wpdb->get_results($sql);
}

function rsvpmail_confirm_email($e) {
	if(rsvpmail_contains_email($e)) {
		global $wpdb;
		$table = rsvpmaker_guest_list_table();

		$wpdb->query($wpdb->prepare("UPDATE %i SET active=1 WHERE email=%s ",$table,$e));	
	}
}

function rsvpmaker_guest_list_lookup_by_email ($email) {
	$email = trim(strtolower($email));
	global $wpdb;
	$table = rsvpmaker_guest_list_table();
	$sql = $wpdb->prepare("SELECT * FROM %i WHERE email=%s ",$table, $email);
	return $wpdb->get_row($sql);
}

function rsvpmaker_guest_list_add($email, $first_name = '', $last_name='', $segment='', $active=1) {
	$first_name = sanitize_text_field($first_name);
	$last_name = sanitize_text_field($last_name);
	$email = trim(strtolower($email));
	if(!is_email($email))
		return 'Please enter a valid email address';
	global $wpdb;
	$output = '';
	$id = $exists = $confirmed = 0;
	$table = rsvpmaker_guest_list_table();
	$sql = $wpdb->prepare("SELECT * FROM %i where LOWER(email) = LOWER(%s)",$table,$email);
	$row = $wpdb->get_row($sql);
	$is_problem = rsvpmail_is_problem($email);
	if(!empty($row)) {
		$exists = $id = $row->id;
		$active = $confirmed = $row->active;
	}

	$values = array('email'=>$email,'first_name'=>$first_name,'last_name'=>$last_name,'active'=>$active);
	if($id) 
	{
		$wpdb->update($table,$values,array('id'=>$id));
	}
	else {
		$wpdb->insert($table,$values);
		$id = $wpdb->insert_id;
	}
	if($id && !empty($segment)) {
		$sql = $wpdb->prepare("SELECT * from %i WHERE guest_id=%d AND meta_key='segment' AND meta_value=%s",$table."_meta",$id,$segment);
		$row = $wpdb->get_row($sql);
		if(!$row) {
			$add = array('guest_id'=>$id,'meta_key'=>'segment','meta_value'=>$segment);
			$wpdb->show_errors();
			$wpdb->insert($table.'_meta',$add);
		}
	}

	$list_active = get_option('rsvpmaker_guest_list_active');
	if($is_problem && strpos($is_problem,'Spam') !== false) 
		$output .= 'There is a problem with your email address ('.$is_problem.') that can only be resolved by the website administrator. Contact '.get_bloginfo('admin_email').'.';
	elseif($exists && $confirmed && !$is_problem)
		$output .= '<p>You are already a confirmed member of the email list.</p>';
	elseif(!$active && $list_active) {
		//confirmation required
		$mail['to'] = $email;
		//test
		$mail['subject'] = 'Please confirm your subscription to the email list for '.$email;
		$mail['from'] = get_bloginfo('admin_email');
		$mail['fromname'] = get_option('blogname');
		$confirm = site_url('?rsvpmail_subscribe='.$email);
		$trace = $_SERVER['SERVER_NAME'].' '.$_SERVER['REQUEST_URI'] . ' '.$_SERVER['REMOTE_ADDR'];
		$mail['html'] = sprintf('<p>Please <a href="%s">confirm your subscription</a> to the email list.</p><p>Follow this link to confirm<br><a href="%s">%s</a></p><p>If you did not initiate a subscription request, please ignore this note and accept our apologies.</p><p style="margin-top:50px;">%s</p>',$confirm,$confirm,$confirm,$trace);
		rsvpmailer($mail);
		$output .= 'Please check your email for a message asking you to confirm your subscription.';
		if($is_problem)
			$output .= 'There is a problem with your email address ('.$is_problem.') but you can resolve it when you confirm your subscription.';
		elseif($exists)
			$output .=  ' Looks like you may have signed up previously but not confirmed your subscription.';
	}
	return $output;
}

function rsvpmaker_add_contact_segment($id, $segment='') {
	global $wpdb;
	$table = rsvpmaker_guest_list_table();
	if($id && !empty($segment)) {
		$sql = $wpdb->prepare("select * from %i where guest_id=%d and meta_key='segment' and meta_value=%s ",$table."_meta",$id,$segment);
		if(!$wpdb->get_row($sql)) {
			$sql = $wpdb->prepare("insert into %i SET guest_id=%d, meta_key='segment', meta_value=%s ",$table."_meta",$id,$segment);
			$wpdb->query($sql);	
		}
	}
}

function rsvpmaker_email_segments_dropdown($field_name='segment', $echo = true, $selected = '') {
	global $wpdb;
	$table = rsvpmaker_guest_list_table();
	
	$segments = get_option('rsvpmail_segments');
	if(!is_array($segments))
		$segments = array();
	if(empty($segments['rsvp_form_signup']))
		$segments['rsvp_form_signup'] = 'RSVP Form Signup';
	
	// Get count of recipients in general list
	$general_count = $wpdb->get_var($wpdb->prepare('SELECT count(*) from %i', $table));
	$general_count = (int) $general_count;
	
	// Build array of segments with their counts for sorting
	$segments_with_counts = array();
	foreach($segments as $index => $segment) {
		if(!empty($segment)) {
			// Count recipients in this segment
			$sql = $wpdb->prepare(
				"SELECT count(distinct %i.id) from %i LEFT JOIN %i ON %i.id = %i.guest_id WHERE %i.meta_key='segment' AND %i.meta_value=%s",
				$table."_meta", $table."_meta", $table, $table, $table."_meta", $table."_meta", $table."_meta", $index
			);
			$segment_count = $wpdb->get_var($sql);
			$segment_count = (int) $segment_count;
			
			$segments_with_counts[] = array(
				'index' => $index,
				'name' => $segment,
				'count' => $segment_count
			);
		}
	}
	
	// Sort segments by count in descending order
	usort($segments_with_counts, function($a, $b) {
		return $b['count'] - $a['count'];
	});
	
	$segment_options = '<option value="">General List (' .  esc_html($general_count) . ')</option>';
	foreach($segments_with_counts as $seg) {
		$s = ($seg['index'] == $selected) ? ' selected="selected" ' : '';
		$segment_options .= sprintf('<option value="%s" %s>%s (%d)</option>', esc_attr( $seg['index'] ), $s,  esc_html( $seg['name'] ), $seg['count'] );
	}
	
	$output = sprintf('<select name="'.$field_name.'">'.$segment_options.'</select>');
	if($echo)
		echo wp_kses($output, dcarr_kses_form());
	return $output;
}

function rsvpmaker_guest_list() {
	global $wpdb;
	$table = rsvpmaker_guest_list_table();
	rsvpmaker_admin_heading( esc_html__( 'RSVPMaker Email List','rsvpmaker'),__FUNCTION__);
	$active = (int) get_option('rsvpmaker_guest_list_active');
	$segments = get_option('rsvpmail_segments');
	if(!is_array($segments))
		$segments = array();
	if(empty($segments['rsvp_form_signup']))
		$segments['rsvp_form_signup'] = 'RSVP Form Signup';

	$mailpoet_table = $wpdb->prefix.'mailpoet_subscribers';

	$totalcount = $wpdb->get_var($wpdb->prepare('SELECT count(*) from %i',$table));
	$active_list = get_rsvpmaker_guest_list();
	$activecount = sizeof($active_list);

	if(isset($_GET['latest'])) {
		$results = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY id DESC LIMIT 0, 100",$table));// 
		foreach($results as $row)
		{
			print_r($row);
			echo '<br/>';
		}
	}

	if(isset($_GET['testlist'])) {
		$wpdb->query($wpdb->prepare("DELETE FROM %i where email LIKE '%example.com' ",$table));
		echo '<div class="notice"><p>Resending email requesting confirmation</p></div>';
		for($i = 1; $i < 10000; $i++) {
			rsvpmaker_guest_list_add('test'.$i.'@localhost.com', 'Testy '.$i,'Tester');
		}
	}

	if(!empty($_POST[ RSVPMAKER_NONCE_FIELD ])  && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ))
	{	
		if(isset($_POST['active'])) {
			$active = intval($_POST['active']);
			update_option('rsvpmaker_guest_list_active',$active);	
		}

		$segment = '';
		if(isset($_POST['newsegment'])) {
			$segment = sanitize_text_field($_POST['newsegment']);
			$segmentindex = preg_replace('/[^a-z0-9]/',' ',trim(strtolower($segment)));
			$segmentindex = trim($segmentindex);
			if(!empty($segmentindex)) {
				$segments[$segmentindex] = $segment;
				ksort($segments);
				update_option('rsvpmail_segments',$segments);
				$segment = $segmentindex;	
			}
		}
		if(empty($segment) && !empty($_POST['segment']) )
			$segment = sanitize_text_field($_POST['segment']);

		if(!empty($_POST['email'][0]))
		{
			foreach($_POST['email'] as $index => $email) {
				if(rsvpmail_contains_email($email)) {
					$first_name = sanitize_text_field($_POST['first_name'][$index]);
					$last_name = sanitize_text_field($_POST['last_name'][$index]);
					rsvpmaker_guest_list_add($email, $first_name,$last_name,$segment);
				}
			}
		}
		if(isset($_POST['add_to_segment']) && !empty($_POST['segment'])) {
			$segment = sanitize_text_field($_POST['segment']);
			foreach($_POST['add_to_segment'] as $id) {
				echo "<br>". esc_html($id)." ". esc_html($segment);
				rsvpmaker_add_contact_segment(intval($id), $segment);
			}
		}

		if(isset($_POST['unsegment'])) {
			$metatable = $table.'_meta';
			foreach($_POST['unsegment'] as $id => $segment) {
				$sql = $wpdb->prepare("delete from %i where guest_id=%d AND meta_key='segment' AND meta_value=%s",$metatable,$id,$segment);
				$wpdb->query($sql);
			}
		}
		if(isset($_POST['mailpoet'])) {
			$segment = sanitize_text_field($_POST['segment']);
			
			$results = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status='subscribed' ",$mailpoet_table));
			if($results) {
				printf('<p>Importing %s confirmed subscribers from MailPoet</p>',absint(sizeof($results)));
				foreach($results as $index => $row) {
					rsvpmaker_guest_list_add($row->email, $row->first_name,$row->last_name,$segment);
				}	
			}
		}

		if(!empty($_POST['delete']))
		{
			echo '<div class="notice"><p>Deleting selected emails</p></div>';
			foreach($_POST['delete'] as $id) {
				if(is_numeric($id)) {
					
					$wpdb->query($wpdb->prepare("delete from %i where id = %d",$table,$id));	
				}
			}
		}

		if(!empty($_POST['resend']))
		{
			echo '<div class="notice"><p>Resending email requesting confirmation</p></div>';
			$mail['from'] = get_option('admin_email');
			$mail['fromname'] = get_option('blogname');
			$mail['subject'] = 'Please confirm your subscription to the email list for '.$mail['fromname'];
			foreach($_POST['resend'] as $id) {
				
				$mail['to'] = $wpdb->get_var($wpdb->prepare("select email from %i where id = %d",$table,$id));
				$confirm = site_url('?rsvpmail_subscribe='.$mail['to']);
				$mail['html'] = "<p>We have your email list signup on file but need confirmation before we can add you to our active list.</p>";
				$mail['html'] .= sprintf('<p>Please <a href="%s">confirm your subscription</a> to the email list.</p><p>Follow this link to confirm<br><a href="%s">%s</a></p><p>If you did not initiate a subscription request, please ignore this note and accept our apologies.</p>',$confirm,$confirm,$confirm);
				rsvpmailer($mail);
			}
		}
		rsvpmaker_email_textarea($segment);
		rsvpmaker_email_upload_to_array($segment);
	}

	if(!is_array($segments))
		$segment_options = '<option value="">None Configured</option>';
	else {
		$segment_options = '<option value="">General List</option>';
		foreach($segments as $index => $segment) {
			if(!empty($segment))
				$segment_options .= sprintf('<option value="%s">%s</option>', esc_attr( $index ),  esc_html( $segment ) );
		}
	}

	if(isset($_POST['edit_email']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION )) {
		$sql = $wpdb->prepare("update %i set email=%s, first_name=%s,last_name=%s WHERE id=%d",$table,sanitize_text_field($_POST['edit_email']),sanitize_text_field($_POST['first_name']),sanitize_text_field($_POST['last_name']),intval($_POST['id']));
		$wpdb->query($sql);
	}

	if(isset($_GET['edit'])) {
		$row = $wpdb->get_row($wpdb->prepare("select * from %i where id=%d",$table,$_GET['edit']));
		printf('<form method="post" action="%s">',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list')));
		//patchstack fix
		printf('<div>Email</div><div><input type="text" name="edit_email" value="%s"> ></div><div>First Name</div><div><input type="text" name="first_name" value="%s"></div><div>Last Name</div><div><input type="text" name="last_name" value="%s"></div><input type="hidden" name="id" value="%d"> </p>',esc_attr($row->email),esc_attr($row->first_name),esc_attr($row->last_name),absint($row->id));
		submit_button('Update');
		wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
		echo '</form>';	
	}

	?>
	<p>This built-in email list is an optional feature of RSVPMaker that allows you to maintain an email list from within WordPress, independent of an external service such as Mailchimp or MailPoet. For lists of more than 100 recipients, consider using the <a href="https://rsvpmaker.com/rsvpmaker-postmark/">RSVPMaker Mailer for Postmark</a> integration for better management of anti-spam issues.</p>
	<?php
	printf('<p>You can <a href="%s">export the list</a>, work with it in a spreadsheet, and import it again. Or use the form below to make changes.</p>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list&rsvpmail_csv&' . RSVPMAKER_NONCE_FIELD . '='.wp_create_nonce( RSVPMAKER_NONCE_ACTION ))));

	printf('<form method="post" enctype="multipart/form-data" action="%s">',esc_url(admin_url('admin.php?page=rsvpmaker_guest_list')));
	wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
	if($active)
		printf('<p>%s <input type="radio" name="active" value="1" checked="checked"> %s <input type="radio" name="active" value="0" > %s </p>', esc_html__( 'Active','rsvpmaker'), esc_html__( 'Yes','rsvpmaker'), esc_html__( 'No','rsvpmaker'));
	else
		printf('<p>%s <input type="radio" name="active" value="1"> %s <input type="radio" name="active" value="0"  checked="checked"> %s </p>', esc_html__( 'Active','rsvpmaker'), esc_html__( 'Yes','rsvpmaker'), esc_html__( 'No','rsvpmaker'));
		rsvpmaker_add_to_list_on_rsvp_form();
		rsvpmail_signup_page_add();
		printf('<p>See <a href="%s">other options</a> including popup mailing list signup prompt.</p>',esc_url(admin_url('options-general.php?page=rsvpmaker_settings&tab=email')));
		echo '<p>Any email recipients you add through this screen should be people who have given explicit permission. You can add contacts to the list one of three ways.</p><ol>';
		printf('<li>%s: Email <input type="text" name="email[]"> First Name <input type="text" name="first_name[]"> Last Name <input type="text" name="last_name[]"> </li>', esc_html__( 'One at a time','rsvpmaker'));
		printf('<li>%s: <input type="file" name="upload_file" /><br>You can upload a CSV data file with columns in the order email, first name, and last name, such as a list exported from Mailchimp.</li>', esc_html__( 'Select file to upload','rsvpmaker'));
		printf('<li>%s: One contact per line with email, first name, last name (separated with commas or tabs)<br><textarea name="emailtextarea" rows="3" cols="80" placeholder="email@example.com,First Name,Last Name" /></textarea></li>', esc_html__( 'Copy-Paste','rsvpmaker'));
		echo '</ol>';

		
		if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s ",$mailpoet_table)))
			printf('<p><input type="checkbox" name="mailpoet" value="1" /> %s</p>', esc_html__( 'Import MailPoet subscriber list','rsvpmaker'));
		printf('<p>List segment (optional): <select name="segment">%s</select>.</p>',wp_kses($segment_options, dcarr_kses_form()));
	submit_button();
	echo '</form>';

	printf('<form method="post" action="%s"><h3>New Segment</h3> <input type="text" name="newsegment">',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list')));
	submit_button('Add');
	wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
	echo '</form>';

		echo '<h2>'. esc_html__( 'Current List','rsvpmaker').' (total: '. absint($totalcount).' active: '. absint($activecount) .')</h2>';
		$start = (isset($_GET['start'])) ? intval($_GET['start']) : 0;
		$search = (isset($_GET['s'])) ? sanitize_text_field($_GET['s']) : '';
		if(isset($_GET['unconfirmed']))
			$list = $wpdb->get_results($wpdb->prepare("SELECT * from %i WHERE active=0",$table));
		elseif(isset($_GET['segment_list'])) {
			$segment_list = sanitize_text_field($_GET['segment_list']);
			$list = get_rsvpmaker_email_segment($segment_list);
		}
		else
			$list = get_rsvpmaker_guest_list($start, 500, 0, $search);
		printf('<form method="get" action="%s"><input type="hidden" name="post_type" value="rsvpemail"><input type="hidden" name="page" value="rsvpmaker_guest_list"><input type="text" name="s"><button>Search</button> or <a href="%s&unconfirmed=1">show unconfirmed</a></form>',esc_url(admin_url('edit.php')),esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list')));
		$nextprev = rsvpmaker_guestlist_nextprev($start);
		echo "<p>".wp_kses_post($nextprev);
		if($segments) {
			echo '<br />View / Edit Segments: ';
			$seg = [];
			foreach($segments as $key => $segment)
				$seg[] = sprintf('<a href="%s">%s</a>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list&segment_list='.$key)),$segment);
			if(isset($_GET['segment_list']))
				$seg[] = sprintf('<a href="%s">%s</a>',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list')),'All');
			echo wp_kses_post(implode(' | ',$seg));
		}
		echo '</p>';
		if(empty($list))
			echo '<p>Empty</p>';
		else {
			printf('<form method="post" action="%s">',esc_url(admin_url('admin.php?page=rsvpmaker_guest_list')));
			echo '<div style="width: 200px; margin-left: auto; margin-right: auto;">';
			submit_button('Apply to Checked Items Below');
			echo '</div>';
			echo '<table class="wp-list-table widefat striped"><tr><th>Delete</th><th>Email</th><th>First Name</th><th>Last Name</th><th>Segment</th><th>Add checked to<br>'.wp_kses( rsvpmaker_email_segments_dropdown('segment',false), dcarr_kses_form() ).'<br></th></tr>';
			foreach($list as $index => $item) {
				$prompt = rsvpmail_is_problem($item->email) ? '<br><strong>Unsubscribed or Error</strong>' : '';
				if(empty($prompt))
					$prompt = ($item->active) ? '' : '<br><strong>Not confirmed.</strong> <input type="checkbox" name="resend[]" value="'.$item->id.'"> Resend confirmation prompt? <button>Submit</button>';
				$segment_remove = '';
				if(!empty($segment_list) && strpos($item->segment,$segment_list) !== false) {
					$segment_remove = sprintf('<br><input type="checkbox" name="unsegment[%d]" value="%s" /> Remove from %s',$item->id,$segment_list,$segment_list);
				}
				printf( '<tr><td><input type="checkbox" name="delete[]" value="%s"> <a href="%s">Edit</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s%s</td><td><input type="checkbox" name="add_to_segment[]" value="%s"></td></tr>', esc_attr( $item->id ), esc_url( admin_url( 'edit.php?post_type=rsvpemail&page=rsvpmaker_guest_list&edit=' . $item->id ) ), wp_kses( $item->email . $prompt, dcarr_kses_form() ),  esc_html( $item->first_name ),  esc_html( $item->last_name ),  esc_html( $item->segment ), wp_kses( $segment_remove, dcarr_kses_form() ), esc_attr( $item->id ) );
			}
			echo '</table>';
			wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
			echo '<div style="width: 200px; margin-left: auto; margin-right: auto;">';
			submit_button('Apply to Checked Items Above');
			echo '</div>';
			echo '</form>';
			echo wp_kses_post($nextprev);
		}
}

function rsvpmaker_email_textarea($segment = '') {
	$array  = array();
	if ( ! empty( $_POST['emailtextarea']) ) {
		$delimiter = strpos($_POST['emailtextarea'],',') ? ',' : "\t";
		$lines = explode("\n",$_POST['emailtextarea']);
		foreach($lines as $line) {
			$cells = explode($delimiter,$line);
			$email = trim($cells[0]);
			if(!rsvpmail_contains_email($email))
				continue;
			array_push($array,$cells); 
		}
	}

	if ( ! empty( $array ) ) {
		$count = 0;
		foreach ( $array as $linenumber => $cells ) {
				$email = $cells[0];
				if(rsvpmail_contains_email($email)) {
					$first_name = empty($cells[1]) ? '' : trim($cells[1]);
					$last_name = empty($cells[2]) ? '' : trim($cells[2]);
					rsvpmaker_guest_list_add($email, $first_name, $last_name,$segment);
					$count++;
				}
		}
		if($count) {
			echo '<p>' . sprintf( _n( '%d email added.', '%d emails added.', $count ), $count ) . '</p>';
		}
	}
}

function rsvpmaker_email_upload_to_array($segment = '') {
	$csv_array  = array();

	if ( ! empty( $_FILES['upload_file']['tmp_name'] ) ) {
		$file = fopen( sanitize_text_field($_FILES['upload_file']['tmp_name']), 'r' );
		if ( $file ) {
			while ( ( $line = fgetcsv( $file ) ) !== false ) {
				// $line is an array of the csv elements
				array_push( $csv_array, $line );
			}
			fclose( $file );
		}
	}

	if ( ! empty( $csv_array ) ) {
		$count = 0;
		$segments = get_option('rsvpmail_segments');
		foreach ( $csv_array as $linenumber => $cells ) {
				$email = $cells[0];
				if(rsvpmail_contains_email($email)) {
					$first_name = empty($cells[1]) ? '' : sanitize_text_field($cells[1]);
					$last_name = empty($cells[2]) ? '' : sanitize_text_field($cells[2]);
					$active = (isset($cells[3])) ? intval($cells[3]) : 1;
					$segment = (isset($cells[4])) ? sanitize_text_field($cells[4]) : '';
					if($segment && empty($segments[$segment])) {//new segment or capitalized
						$segment = preg_replace('/[^a-z0-9]/',' ',trim(strtolower($segment)));
						if(empty($segments[$segment])) {
							$segments[$segment] = ucwords($segment);
							ksort($segments);
							update_option('rsvpmail_segments',$segments);
						}
					}
					rsvpmaker_guest_list_add($email, $first_name, $last_name,$segment,$active);
					$count++;
				}
		}
		if($count) {
			echo '<p>' . sprintf( _n( '%d email added.', '%d emails added.', $count ), $count ) . '</p>';
		}
	}
}

function rsvpmaker_email_to_name($to) {
	$name = '';
	global $wpdb;
	$sql = $wpdb->prepare("select display_name from %i WHERE LOWER(user_email) = LOWER(%s) ",$wpdb->users,$to);
	$name .= $wpdb->get_var($sql);
	if(!empty($name)) {
		return $name;
	}
	$sql = $wpdb->prepare("select * from %i WHERE LOWER(email) = LOWER(%s) ",$wpdb->prefix."rsvpmaker",$to);
	$row = $wpdb->get_row($sql);
	if(!empty($row->first) || !empty($row->last)) {
		$name .= $row->first.' '.$row->last;
		return $name;
	}
	$table = rsvpmaker_guest_list_table();
	$sql = $wpdb->prepare("select * from %i WHERE LOWER(email) = LOWER(%s) ",$table,$to);
	$row = $wpdb->get_row($sql);
	if(!empty($row->first_name) || !empty($row->last_name)) {
		$name = $row->first_name.' '.$row->last_name;
		return $name;
	}
	return $name;
}

function rsvpmaker_guest_email_welcome($email) {
	global $post;
	$welcome_id = get_option('rsvpmaker_guest_email_welcome');
	if(!$welcome_id || !get_option('rsvpmaker_guest_list_active') || rsvpmaker_on_guest_email_list($email))
		return;
	$wpost = get_post($welcome_id);
	if(!$wpost)
		return;
	$mail['to'] = $email;
	$mail['from'] = get_bloginfo('admin_email');	
	$mail['fromname'] = get_bloginfo('name');
	$mail['subject'] = $wpost->post_title;
	$mail['html'] = rsvpmaker_email_html($wpost->post_content);
	$result = rsvpmailer($mail);
	echo '<p><em>Watch for a welcome email.</em></p>';
}

function rsvpmaker_on_guest_email_list($email, $checkuserlist = true) {
	$status = false;
	global $wpdb;
	if($checkuserlist)
	{
		$sql = $wpdb->prepare("select ID from %i WHERE LOWER(user_email) = LOWER(%s) ",$wpdb->users,$email);
		$id = $wpdb->get_var($sql);
		if($id) {
			return true;
		}	
	}
	$table = rsvpmaker_guest_list_table();
	
	return $wpdb->get_row($wpdb->prepare("select * from %i WHERE LOWER(email) = LOWER(%s) ",$table,$email));
}

function rsvpmaker_emailpostorposts($atts) {
global $wp_query, $post;
if(empty($post))
	$post = new stdClass();
$post->post_type = 'post';
$backup = $wp_query;
ob_start();

$args = array();
if(!empty($atts['selection']) && is_numeric($atts['selection']))
	$args['p'] = intval($atts['selection']);
else {
	$posts_per_page = (isset($atts['posts_per_page'])) ? intval($atts['posts_per_page']) : 1;
	$args = array( 
		'posts_per_page' => $posts_per_page,
		'post_type' => 'post',
		'orderby' => 'date',
		'order' => 'DESC'
	);
	if(isset($atts['selection']) && !is_numeric($atts['selection']))
		$args['category_name'] =  sanitize_text_field($atts['selection']);
}
// the query
$wp_query = new WP_Query( $args );
if(!$wp_query->have_posts()) {
	return '';
}
?>
<div class="email-posts">
<?php while ( have_posts() ) : the_post(); 
$permalink = get_permalink();
?>
<div class="email-post">
<h2><a href="<?php echo esc_url($permalink); ?>"><?php the_title(); ?></a></h2>
<?php
$thumburl = get_the_post_thumbnail_url($post);
if($thumburl)
	printf('<figure><img src="%s" style="max-width: %s" ></figure>',esc_url($thumburl),esc_attr('90%'));
?>
<p class="the_excerpt"><?php echo wp_kses_post($excerpt = get_the_excerpt());?></p>
<?php 
if(!strpos($excerpt,$permalink))
{
?>
<p class="email-read-more"><a href="<?php echo esc_url($permalink.'#more-'.$post->ID); ?>"><?php  esc_html_e( 'Read More','rsvpmaker'); ?></a></p>
<?php 
}
?>
</div>
<?php endwhile; // End of the loop. ?>
</div>
<?php
$wp_query = $backup;
wp_reset_postdata();
return ob_get_clean();//'hello from the server '.var_export($atts,true);
}


function rsvpmaker_email_add_name($email,$name) {
	if(empty($name) || strpos($email,'<')  || strpos($email,'"'))
		return $email;
	return "\"". str_replace("&#039;","'",str_replace('"','\"',($name)))."\" <".$email.">";
}

function rsvpmaker_queue_post_type() {
	register_post_status('rsvpmessage',array('label'=>'Group Message','internal'=>true,'show_in_admin_status_list'=>true,'show_in_admin_all_list'=>false));
}

add_action('rsvpmail_latest_post_promo_check','rsvpmail_latest_post_promo_check');
function rsvpmail_latest_post_promo_check() {
	//is there a new post that has been missed?
	$posts = query_posts( array('posts_per_page'=>1,'post_type'=>'post','post_status'=>'publish') );
    $featured = array_shift($posts);
	if(!$featured) {
		return;
	}
	$promo_id = get_post_meta($featured->ID,'promo_email',true);
	// error_log("rsvpmail_latest_post_promo_check promo_id $promo_id post ID ".$featured->ID.' '.$featured->post_title);
	$retry = false;
	if($promo_id) {
		if(rsvpmaker_postmark_is_live())
			{
			if(!get_post_meta($promo_id,'rsvpmail_sent_postmark',true))
				$retry = true;
			}
			else {
				// error_log($promo_id .' email sent');
			}
	}
	else 
		$retry = true;//no promo id, should have been set by rsvpmail_latest_post_promo

	if($retry) {
		if(!defined('RSVPMAKER_DEBUG'))
			$retry = false;
		// error_log("rsvpmail_latest_post_promo_check retry post ID ".$featured->ID.' '.$featured->post_title);
		$args = get_option('rsvpmaker_new_post_promos');
		if(empty($args) || (empty($args['notify']) && empty($args['promo_type'])))
			return;
		$args['time'] = '+1 minutes';
		$args['retry'] = true;
		$subject_html = rsvpmail_latest_post_promo($args);
		$message = 'rsvpmail retry for '.$subject_html['subject'];
		return $message;
	}
	else {
		$message = 'already sent promo, post ID '.$featured->ID.' '.$featured->post_title;
		return $message;
	}
}

function rsvpmail_latest_post_promo($args = array()) {
	// error_log("rsvpmail_latest_post_promo called ".var_export($args,true));
	global $rsvp_options, $wpdb;
	if(empty($args['additional_posts'])) $args['additional_posts'] = 4; 
	if(empty($args['paragraphs'])) $args['paragraphs'] = 5; 
	$posts = get_posts( array(
    'posts_per_page' => (int) $args['additional_posts'] + 1,
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'no_found_rows'  => true, // Saves DB memory by bypassing pagination calculation
	) );
    $featured = array_shift($posts);
	$promo_id = get_post_meta($featured->ID,'promo_email',true);
	if($promo_id) //update rather than create
		$new['ID'] = $promo_id;
    $permalink = get_permalink($featured->ID);
    $new['post_title'] = $featured->post_title;
    $html = '<!-- wp:heading -->
    <h2 class="wp-block-heading"><a class="headline-link" href="'.$permalink.'">'.$featured->post_title.'</a></h2>
    <!-- /wp:heading -->
    '."\n";
    $html .= rsvpmail_post_excerpt($featured, intval($args['paragraphs']));
	if(!empty($posts)) {
		$html .= '<!-- wp:heading -->
		<h2 class="wp-block-heading">More Headlines</h2>
		<!-- /wp:heading -->
		';
		foreach($posts as $p) {
			$permalink = get_permalink($p->ID);
			$html .= '<!-- wp:heading {"level":3} -->
			<h3 class="wp-block-heading"><a href="'.$permalink.'">'.$p->post_title.'</a></h3>
			<!-- /wp:heading -->
			';
		}		
	}
	$html = rsvpmailer_default_block_template_wrapper($html);
	if(!empty($args['preview']))
		return array('subject' => $featured->post_title,'html' => '<p>(Preview)</p>'.$html);
	$new['post_content'] = $html;
    $new['post_type'] = 'rsvpemail';
    $new['post_status'] = 'publish';
	// Temporarily unhook if any actions monitor rsvpemail transitions
	remove_action( 'transition_post_status', 'rsvpmail_schedule_latest_posts_notification', 10 );
	$promo_id = wp_insert_post( $new );
	add_action( 'transition_post_status', 'rsvpmail_schedule_latest_posts_notification', 10, 3 );
	add_post_meta($featured->ID,'promo_email',$promo_id);
	$schedule = '';
	if(!empty($args['promo_type']) && 'auto' == $args['promo_type'])
		{
			$from_options = get_rsvpemail_from_settings();
			if(empty($from_options['email-name']))
				$from_options['email-name'] = get_option('blogname');
			if(empty($from_options['email-from']))
				$from_options['email-from'] = get_option('admin_email');
			$t = rsvpmaker_strtotime($args['time']);
			if($t < time())
				$t += DAY_IN_SECONDS;
			$segment = empty($args['segment']) ? 'general' : $args['segment'];
			$parts = preg_match('/<p>(.+?)<\/p>/',$html,$match);
			$preview = strip_tags($match[1]);
			$preview = preg_replace('/[^A-Za-z0-9\s\:\.\?\!]/', ' ', $preview);
			if(strlen($preview) > 200)
				$preview = substr($preview,0,200).' ...';
			$postvars['preview_text'] = $preview;
			$postvars['from_name'] = $from_options['email-name'];
			$postvars['from_email'] = $from_options['email-from'];
			$postvars['subject'] = $featured->post_title;
			$postvars['rsvp_guest_list'] = 1;
			$postvars['post_id'] = $promo_id;
			$postvars['segment'] = $args['segment'];
			$posthash = crc32(var_export($postvars,true));
			update_post_meta($promo_id,'rsvpmail_last_hash',$posthash);
			update_post_meta($promo_id,'scheduled_send_vars'.$posthash,$postvars);
			update_post_meta($promo_id,'pending_post_promo',$t);
			wp_unschedule_hook('rsvpmailer_post_promo');
			wp_schedule_single_event( $t,'rsvpmailer_post_promo');
			$cancel = array(RSVPMAKER_NONCE_FIELD => wp_create_nonce( RSVPMAKER_NONCE_ACTION ),'cancel_promo'=>1);
			$schedule = sprintf('<p><em>Scheduling to send at %s to %s mailing list. Options: <a href="%s">Edit</a> | <a href="%s">Send Now</a> | <a href="%s">Cancel</a>.</em></p>',rsvpmaker_date($rsvp_options['short_date'].' '.$rsvp_options['time_format'],$t), $segment, esc_url(admin_url("post.php?post=$promo_id&action=edit")), esc_url(get_permalink($promo_id)), esc_url(add_query_arg($cancel,get_permalink($promo_id))) );
			$html = $schedule.$html;
			if(defined('RSVPMAKER_DEBUG')) {
				// error_log($postvars['subject'].' scheduling to run at '.rsvpmaker_date($rsvp_options['time_format'],$t));
			}
		}
	else {
		$html = sprintf('<p><a href="%s">Preview/Send Now</a></p>
<p><a href="%s">Edit</a></p>',add_query_arg('verify',wp_create_nonce( 'verify_email' ),get_permalink($promo_id)),admin_url("post.php?post=$promo_id&action=edit"))."\n\n".$html;
	if(defined('RSVPMAKER_DEBUG')) {
		// error_log('promo type != auto');
	}
	}
	return array('subject' => $featured->post_title,'html' => $html);
}

add_action('rsvpmailer_post_promo','rsvpmailer_post_promo_cron');

function rsvpmailer_post_promo_cron() {
	if(defined('RSVPMAKER_DEBUG')) error_log('rsvpmailer_post_promo_cron function start');
	global $wpdb;
	//added date check to avoid resending old entries, even if pending_post_promo was not deleted
	$promo_id = $wpdb->get_var("SELECT post_id FROM $wpdb->posts JOIN $wpdb->postmeta on $wpdb->posts.ID = $wpdb->postmeta.post_id WHERE meta_key='pending_post_promo' and post_date > DATE_SUB(NOW(), INTERVAL 48 HOUR) ORDER BY post_id DESC ");
	$posthash = 'not set';
	if($promo_id) {
		$posthash = get_post_meta($promo_id,'rsvpmail_last_hash',true);
		rsvpmailer_delayed_send($promo_id,0,$posthash,null,'pending_post_promo');
	}
	if(defined('RSVPMAKER_DEBUG')) error_log('rsvpmailer_post_promo_cron promo found id '.$promo_id .' hash '.$posthash);
}

function rsvpmail_latest_posts_notification_setup() {
	rsvpmaker_admin_heading('New Posts Promo',__FUNCTION__);
	$button_label = get_option('rsvpmail_button_label');
	if(empty($button_label))
		$button_label =  esc_html__( 'Read More','rsvpmaker');
	echo '<style>
	h2 {line-height: 1.5}
	h3 {line-height: 1.5}
	</style>';

	if(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
		echo '<p><strong>WP CRON is disabled. Scheduled promos will not send unless you have a server-side cron job set up to call wp-cron.php.</strong></p>';
	}
	else {
		echo '<p><strong>WP CRON is enabled. Scheduled promos will send automatically.</strong></p>';
		// error_log('WP CRON is enabled. Scheduled promos will send automatically.');
	}

	if(isset($_POST['checkresend']))
		{
		$message = rsvpmail_latest_post_promo_check();
		echo '<div class="notice notice-success"><p>'.wp_kses_post($message).'</p></div>';
		}

	if(isset($_POST['rsvpmail_button_label']))
		{
			$button_label = sanitize_text_field($_POST['rsvpmail_button_label']);
			update_option('rsvpmail_button_label',$button_label);
		}
	else {
		$button_label = get_option('rsvpmail_button_label');
		if(empty($button_label))
			$button_label =  esc_html__( 'Read More','rsvpmaker');	
	}

	if(isset($_POST['rsvpmaker_new_post_promos']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	{
		$args = $_POST['rsvpmaker_new_post_promos'];
		foreach($args as $key => $value)
			$args[$key] = sanitize_text_field($value);
		update_option('rsvpmaker_new_post_promos',$args);
	}
	else {
		$args = get_option('rsvpmaker_new_post_promos');
		if(empty($args))
		$args = array();
		if(empty($args['additional_posts'])) $args['additional_posts'] = 4; 
		if(empty($args['paragraphs'])) $args['paragraphs'] = 5;	
		$args['preview'] = true;
	}

	$subject_html = rsvpmail_latest_post_promo($args);
	if(!empty($args['notify']))
		$promo_type = 'notify';
	else
		$promo_type = (empty($args['promo_type'])) ? '' : $args['promo_type'];
	?>
	<p>RSVPMaker can generate a new posts promotion every time a new item is published to your blog.</p>
	<h3>Preferences</h3>
	<form method="post" action="<?php echo esc_url( admin_url('edit.php?page=rsvpmail_latest_posts_notification_setup') ); ?>">
	<p>Automation: <input type="radio" name="rsvpmaker_new_post_promos[promo_type]" value="0" <?php if(empty($promo_type)) echo 'checked="checked"'; ?> > None <input type="radio" name="rsvpmaker_new_post_promos[promo_type]" value="notify" <?php if('notify' == $promo_type) echo 'checked="checked"'; ?> > Send notifications <input type="radio" name="rsvpmaker_new_post_promos[promo_type]" value="auto" <?php if('auto' == $promo_type) echo 'checked="checked"'; ?> > Send automatically </p>
	<p>Include <input type="text" size="5" name="rsvpmaker_new_post_promos[paragraphs]" value="<?php echo esc_attr($args['paragraphs']); ?>" > paragraphs from the latest post and links to <input type="text" size="5" name="rsvpmaker_new_post_promos[additional_posts]" value="<?php echo esc_attr($args['additional_posts']); ?>" > additional recent posts.</p>
	<p>Label for Read More button <input type="text" name="rsvpmail_button_label" value="<?php echo esc_attr($button_label);?>"></p>
	<p><em>Excerpts will include the specified number of paragraphs or all the text up to the content up to the &lt;-- more --&gt; tag block, if included in the featured post.</em></p>
	<p>Auto send time <input type="time" name="rsvpmaker_new_post_promos[time]" value="<?php if(isset($args['time'])) echo esc_attr($args['time']); else echo '09:00' ?>" > (interpreted as this time tomorrow if the time is past for today)</p> 
	<?php

	echo '<p>Send to: ';
	$segment = (isset($args['segment'])) ? $args['segment'] : '';
	rsvpmaker_email_segments_dropdown('rsvpmaker_new_post_promos[segment]',true,$segment);
	echo '</p>';
	wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
	submit_button();
	echo '</form>';

	if('auto' == $promo_type) {
		echo '<h2>Manually Check Scheduled Promo</h2><form method="post" action="'. esc_url(admin_url('edit.php?page=rsvpmail_latest_posts_notification_setup')).'"><input type="hidden" name="checkresend"/><p><em>If a scheduled post promo did not send on time, click this button to check its status now. If the post was not already sent, it will be scheduled to send now.</em></p>';
		submit_button('Check Now');
		echo '</form>';	
	}
	rsvpmailer_post_promo_summary();

	echo "<h3>New post promo:". esc_html($subject_html['subject']).'</h3>'.wp_kses_post(rsvpmaker_email_html($subject_html['html']));
}

add_action( 'transition_post_status', 'rsvpmail_schedule_latest_posts_notification', 10, 3 );
function rsvpmail_schedule_latest_posts_notification( $new_status, $old_status, $post ) {
    // Prevent recursion, auto-drafts, and non-standard posts
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( 'post' !== $post->post_type || 'publish' !== $new_status || $new_status === $old_status ) {
        return;
    }

    $args = get_option( 'rsvpmaker_new_post_promos' );
    if ( empty( $args ) || ( empty( $args['notify'] ) && empty( $args['promo_type'] ) ) ) {
        return;
    }

    // Schedule the generation to run in background cron to free up the publishing thread
    if ( ! wp_next_scheduled( 'rsvpmail_process_promo_event', array( $post->ID ) ) ) {
        wp_schedule_single_event( time(), 'rsvpmail_process_promo_event', array( $post->ID ) );
    }
}

add_action( 'rsvpmail_process_promo_event', 'rsvpmail_process_promo_callback' );
function rsvpmail_process_promo_callback( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || 'publish' !== $post->post_status ) {
        return;
    }

    $args = get_option( 'rsvpmaker_new_post_promos' );
    $subject_html = rsvpmail_latest_post_promo( $args );

    if ( ! empty( $subject_html['html'] ) ) {
        $mail['to']      = get_bloginfo( 'admin_email' );
        $mail['from']    = get_bloginfo( 'admin_email' );
        $mail['subject'] = 'New post promo: ' . $post->post_title;
        $mail['html']    = $subject_html['html'];
        rsvpmailer( $mail );
    }
}

function rsvpmail_replace_placeholders($content,$description='') {
	global $rsvpmaker_message_type;
	$from_options = get_rsvpemail_from_settings();
	$address = !empty($from_options['mailing_address']) ? $from_options['mailing_address'] : '';
	$company = !empty($from_options['company']) ? $from_options['company'] : get_bloginfo('name');
	
	// Build unsubscribe URL with message_type parameter if available
	$unsub_url = site_url('?rsvpmail_unsubscribe=*|EMAIL|*&rmail=1');
	if(!empty($rsvpmaker_message_type)) {
		$unsub_url = site_url('?rsvpmail_unsubscribe=*|EMAIL|*&rmail=1&message_type='.urlencode($rsvpmaker_message_type));
	}
	
	$content = str_replace('*|UNSUB|*',$unsub_url,$content);
	$content = str_replace('*|REWARDS|*','',$content);
	$content = str_replace('*|LIST:DESCRIPTION|*',$description,$content);
	$content = str_replace('*|LIST:ADDRESS|*',$address,$content);
	$content = str_replace('*|HTML:LIST_ADDRESS_HTML|*',$address,$content);
	$content = str_replace('*|LIST:COMPANY|*',$company,$content);
	$content = str_replace('*|CURRENT_YEAR|*',date('Y'),$content);
	return $content;
}

function rsvpmaker_email_html ($post_or_html, $post_id = 0) {
	$html = '';
	if(is_object($post_or_html)) {
		$html = $post_or_html->post_content;
		$post_id = $post_or_html->ID;
	}
	$html = preg_replace('/srcset="[^"]+"/m','test=""',$html);
	$html = preg_replace('/sizes="[^"]+"/m','',$html);
	if(is_array($post_or_html) && isset($post_or_html['post_content']))
		$html = $post_or_html['post_content'];
	if(is_string($post_or_html))
		$html = $post_or_html;
	if(strpos($html,'-->'))
		$html = do_blocks($html);
	if(strpos($html,']'))
		$html = do_shortcode($html);
	if(strpos($html,'youtu'))
		$html = rsvpmaker_youtube_email($html);
	if(isset($_GET['no_style']))
		update_post_meta($post_id,'rsvpmail_no_style',intval($_GET['no_style']));
	if(empty(get_post_meta($post_id,'rsvpmail_no_style',true)) && empty($_GET['no_style']))
	$html = rsvpmail_filter_style($html);
	$html = str_replace('loading="lazy"','',$html);
	$html = preg_replace('/<(figure|figcaption)/','<div',$html);
	$html = preg_replace('/<\/(figure|figcaption)/','</div',$html);
	//$html = preg_replace('/<img [^>]+srcset[^>]+>/m','',$html);
	$html = preg_replace('/<img [^>]+data-lazy-src[^>]+>/m','',$html);
	$html = preg_replace('/<\/{0,1}noscript>/','',$html);
	$html = rsvpmail_replace_placeholders($html);
	$html = preg_replace_callback('/href="([^"&]+)(")/','add_rsvpmail_arg',$html);		
	return $html;
}

function add_rsvpmail_arg($match) {
	global $rsvpmaker_message_type;
	//remove and restore mailchimp coding if present
	$link = str_replace('*|EMAIL|*','EMAILEMAIL',$match[1]);
	
	// Build unsubscribe URL with message_type parameter if available
	$unsub_url = site_url('?rsvpmail_unsubscribe=*|EMAIL|*');
	if(!empty($rsvpmaker_message_type)) {
		$unsub_url .= '&message_type='.urlencode($rsvpmaker_message_type);
	}
	
	$link = str_replace('*|UNSUB|*',$unsub_url,$link);
	$link = 'href="'.add_query_arg('rmail','1',$link).'"';
	$link = str_replace('EMAILEMAIL','*|EMAIL|*',$link);
	return $link;
}

function rsvpmail_editors_note_ui($post_id) {
global $wpdb;
$notekey = get_rsvp_notekey($post_id);
if(!empty($_POST['notekey']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )	
{
	if(!empty($_POST['notesubject']) || !empty($_POST['notebody']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	{
		global $current_user;
		$newpost['post_title'] = sanitize_text_field(stripslashes($_POST['notesubject']));
		$newpost['post_content'] = wp_kses_post(rsvpautog(stripslashes($_POST['notebody'])));
		$newpost['post_type'] = 'post';
		$newpost['post_status'] = sanitize_text_field($_POST['status']);
		$newpost['post_author'] = $current_user->ID;
		$chosen = wp_insert_post( $newpost );
	}
	elseif('reset' == $_POST['status'])
		delete_post_meta($post_id,sanitize_text_field($_POST['notekey']));
	elseif(!empty($_POST['chosen']))
		$chosen = intval($_POST['chosen']);
	if($chosen)
		update_post_meta($post_id,sanitize_text_field($_POST['notekey']),$chosen);
}
else
	$chosen = get_post_meta($post_id,$notekey,true);

printf('<form action="%s" method="post">',esc_url(admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_scheduled_email_list&editor_note='.$post_id)));
wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD );
?>
<h3 id="editorsnote"><?php  esc_html_e("Add Editor's Note for",'rsvpmaker'); if(empty($stamp)) echo ' Next broadcast'; else echo ' '. esc_html($ts);?> (optional)</h3>

<input type="hidden" name="notekey" value="<?php echo esc_attr($notekey); ?>">

<p><?php  esc_html_e("A blog post, either public or draft, can be featured as the editor's note at the top of your next email newsletter broadcast. The content of the post title will be added to the end of the email subject line, and the content of the post (up to the more tag, if included) will be included in the body of your email.",'rsvpmaker');?></p>

<?php
$ts = rsvpmaker_next_scheduled($post_id);
$recent = $wpdb->get_results("SELECT ID, post_title, post_status FROM $wpdb->posts WHERE post_type='post' AND (post_status='publish' OR post_status='draft') ORDER BY ID DESC LIMIT 0,20");
if(is_array($recent))
foreach($recent as $blog)
	{
	$s = ($blog->ID == $chosen) ? ' selected="selected"' : '';
	if($blog->ID == $chosen)
		$chosentitle = $blog->post_title;
	$title = ($blog->post_status == 'draft') ? $blog->post_title. ' (draft)' : $blog->post_title;
	$blog_options .= sprintf('<option value="%d" %s>%s</option>',esc_attr($blog->ID),$s, esc_html($title));
	}

if($chosen)
{
	$blog = get_post($chosen);
	$chosentitle = $blog->post_title;
	$blog_options .= sprintf('<option value="%d" selected="selected">%s</option><option value="">(Clear Selection)</option>',esc_attr($blog->ID), esc_html($blog->post_title));
	printf('<p>The current editor\'s note is based on the blog post <strong>%s</strong>. <a href="%s">(Edit)</a></p>', esc_html($chosentitle),esc_url(admin_url('post.php?action=edit&post='.(int)$chosen)));
	echo '<p><input type="radio" name="status" value="reset"> Reset</p>';
}
?>

<p><input type="radio" name="status" value="" checked="checked" /> <strong>
<?php  esc_html_e('Pick a blog post to feature','rsvpmaker');?>:</strong> <select name="chosen"><option value=""><?php  esc_html_e('None','rsvpmaker');?></option>
<?php echo wp_kses($blog_options, dcarr_kses_form()); ?></select></p>

<p><input type="radio" name="status" value="draft" /> <strong>Create a draft</strong> based on the headline and message below (will not appear on the live website unless you subsequently choose to publish the draft)<br /><input type="radio" name="status" value="publish" /> <strong>Create and publish</strong> blog based on the headline and message below</strong><br /> <em>(<?php  esc_html_e('This post will be used as the editors note at the top of your broadcast. Making it public on the blog is optional.','rsvpmaker');?>)</em></p>

<p><?php  esc_html_e('Title/Subject','rsvpmaker');?>: <input type="text" name="notesubject" value="" /></p>
<p>Message:<br />
<textarea cols="100" rows="5" name="notebody"></textarea></p>
<?php submit_button(); ?>
</form>
<?php
}

add_action('admin_head','rsvpmaker_editor_css',99);
function rsvpmaker_editor_css() {
echo '<style>'."\n";
echo '
.editor-styles-wrapper div.calendar-background{background-image:url(https://rsvpmaker.com/wp-content/uploads/2016/11/calendar-1600.jpg) !important;background-color: #000 !important; background-repeat:no-repeat;background-attachment:fixed;background-position:centertop;padding-top:15px; !important}
.editor-styles-wrapper .has-blue-background-color{padding: 5px 30px 5px 30px;background-color:#D1DFE4 !important}
';
echo '</style>'."\n";
}

function get_rsvpmail_signup_key () {
	$key = get_option('rsvpmail_signup_key');

	if(empty($key)) {
		$key = wp_generate_password(12,false);
		update_option('rsvpmail_signup_key',$key);
	}
	return $key;
}

function rsvpmail_signup_form( $atts = array() ) {
  // Enqueue the static signup form script
  wp_enqueue_script(
    'rsvpmaker-signup-form',
    plugins_url('assets/signup-form.js', dirname(__FILE__) . '/rsvpmaker.php'),
    array(),
    '1.0.0',
    true
  );

  $key = get_rsvpmail_signup_key();
  $rand = rand();
  
  if(empty($atts['fields'])) {
    $fields = '<p>Email<br><input name="em"> *</p>';
    $fields .= '<p>First Name<br><input name="first"></p>';
    $fields .= '<p>Last Name<br><input name="last"></p>';
  } elseif('first' == $atts['fields']) {
    $fields = '<p>Email<br><input name="em"></p>';
    $fields .= '<p>First Name<br><input name="first"></p>';
  } elseif('email' == $atts['fields']) {
    $fields = '<p>Email<br><input name="em"></p>';
  }

  $fields .= rsvphoney_ui(true);
  $fields .= wp_nonce_field( 'rsvp_mailing_list', 'rsvp_mailing_list', false, false );

  $url = rest_url('rsvpmaker/v1/rsvpmailer_signup/' . $key);
  
  $output = '<form id="email_signup_form' . $rand . '" ';
  $output .= 'data-signup-form="email_signup_form' . $rand . '" ';
  $output .= 'data-signup-url="' . esc_attr($url) . '" ';
  $output .= 'data-signup-message="signup_message' . $rand . '" ';
  $output .= 'method="post">' . "\n";
  $output .= $fields . "\n";
  $output .= '<p><button type="submit" class="rsvpsubscribe">Subscribe</button></p>' . "\n";
  $output .= '</form>' . "\n";
  $output .= '<div id="signup_message' . $rand . '"></div>' . "\n";
  
  return $output;
}

function rsvpmaker_partiallyHideEmail($email)
{
  // use FILTER_VALIDATE_EMAIL filter to validate an email address
  if(filter_var($email, FILTER_VALIDATE_EMAIL))
  {
    // split an email by "@"
    list($first, $last) = explode("@", $email);

    // get half the length of the first part
    $len = floor(strlen($first)/2);

    // partially hide a string by "*" and return full string
    return substr($first, 0, $len) . str_repeat('*', $len) . "@" . $last;
  }
}  

add_shortcode('rsvpmail_editors_note','rsvpmail_editors_note');
add_shortcode('rsvpmail_editors_note_title','rsvpmail_editors_note_title');
function rsvpmail_editors_note($atts) {
$rsvpmail_editors_note = get_rsvpmail_editors_note($atts);
if($rsvpmail_editors_note) {
	if(strpos($rsvpmail_editors_note->post_content,'<!-- wp:more -->')) {
		$parts = explode('<!-- wp:more -->',$rsvpmail_editors_note->post_content);
		$rsvpmail_editors_note->post_content = $parts[0]."\n\n".sprintf("<!-- wp:paragraph -->\n<p><a href=\"%s#more-%d\">Read More</a></p>\n<!-- /wp:paragraph -->\n\n",esc_url(get_permalink($rsvpmail_editors_note->ID)),$rsvpmail_editors_note->ID);
	}
return '<h1>'.$rsvpmail_editors_note->post_title."</h1>\n".rsvpmaker_email_html($rsvpmail_editors_note->post_content);
}
return '';
}
function rsvpmail_editors_note_title($atts) {
$rsvpmail_editors_note = get_rsvpmail_editors_note($atts);
$prefix = isset($atts['prefix']) ? sanitize_text_field($atts['prefix']) : ': ';
$suffix = isset($atts['suffix']) ? sanitize_text_field($atts['suffix']) : '';
if($rsvpmail_editors_note)
	return $prefix.$rsvpmail_editors_note->post_title.$suffix;
}

function get_rsvpmail_editors_note($atts) {
global $rsvpmail_editors_note;
if(empty($rsvpmail_editors_note)) {
	$category_name = isset($atts['category-name']) ? sanitize_text_field($atts['category-name']) : 'rsvpmail-editors-note';
	$withindays = (isset($atts['withindays'])) ? intval($atts['withindays']) : 7;
	$query = new WP_Query( array( 'category_name' => 'rsvpmail-editors-note', 'order' => 'DESC', 'orderby' => 'date', 'post_status' => array('publish','private') ) );
	if(empty($query->posts))
		return 'none';
	$rsvpmail_editors_note = $query->posts[0];
	$posted = rsvpmaker_strtotime($rsvpmail_editors_note->post_date);
	$after = rsvpmaker_strtotime('-'.$withindays.' days');
	if($posted < $after) {
		$rsvpmail_editors_note = null;
		return;
	}
}
return $rsvpmail_editors_note;
}

function rsvpmail_list_rsvpmodal_controller() {
	if(isset($_GET['rmail'])) {
		$result = setcookie('rsvpmail',1,time()+31556952);
		//hooray, already a subscriber
	}
	elseif((!is_user_logged_in() && empty($_COOKIE['rsvpmail']) && empty($_COOKIE['rsvpmail_subscriber']) && empty($_COOKIE['rsvpmail_shown_popup']) && (get_option('rsvpmail_list_rsvpmodal_on') || get_rsvpemail_from_settings_option('rsvpmail_list_rsvpmodal_on'))) || isset($_GET['show_rsvp_popup']))
	{
		// Enqueue the modal script early (before wp_footer)
		wp_enqueue_script(
			'rsvpmaker-modal-popup',
			plugins_url('assets/modal-popup.js', __FILE__),
			array(),
			'1.0.0',
			true
		);
		add_action('wp_head','rsvpmail_list_rsvpmodal_css');
		add_action('wp_footer','rsvpmail_list_rsvpmodal',99);
		setcookie('rsvpmail_shown_popup',1,time()+DAY_IN_SECONDS);
	}
}

function get_rsvpmail_list_rsvpmodal_css() {
	$rsvpmail_list_rsvpmodal_css = get_option('rsvpmail_list_rsvpmodal_css');
	if(!is_array($rsvpmail_list_rsvpmodal_css) || !isset($rsvpmail_list_rsvpmodal_css['header']))
		$rsvpmail_list_rsvpmodal_css = array('width' => '40%', 
'top' => '100px', 
'header' => 'background-color: #004165;
color: white;
padding: 2px 8px;
border-radius: 10px 10px 0 0;',
'footer'=> 'background-color: #004165;
color: white;
padding: 2px 8px;
border-radius: 0 0 10px 10px;
font-style: italic;',
'body' => 'padding: 2px 8px;
color: black;
background-color: #fefefe;'
,'additional' => '');
	return $rsvpmail_list_rsvpmodal_css;
}

function rsvpmail_list_rsvpmodal_css() {
$rsvpmail_list_rsvpmodal_css = get_rsvpmail_list_rsvpmodal_css();
// Ensure all keys exist and are not null
$header = isset($rsvpmail_list_rsvpmodal_css['header']) && $rsvpmail_list_rsvpmodal_css['header'] !== null ? $rsvpmail_list_rsvpmodal_css['header'] : '';
$body = isset($rsvpmail_list_rsvpmodal_css['body']) && $rsvpmail_list_rsvpmodal_css['body'] !== null ? $rsvpmail_list_rsvpmodal_css['body'] : '';
$footer = isset($rsvpmail_list_rsvpmodal_css['footer']) && $rsvpmail_list_rsvpmodal_css['footer'] !== null ? $rsvpmail_list_rsvpmodal_css['footer'] : '';
$additional = isset($rsvpmail_list_rsvpmodal_css['additional']) && $rsvpmail_list_rsvpmodal_css['additional'] !== null ? $rsvpmail_list_rsvpmodal_css['additional'] : '';
?>
<style>
/* The Modal (background) */
.rsvpmodal {
  display: none; /* Hidden by default */
  position: fixed; /* Stay in place */
  z-index: 9999999 !important; /* Sit on top */
  padding-top: <?php echo esc_attr(intval($rsvpmail_list_rsvpmodal_css['top'])); ?>; /* Location of the box */
  left: 0;
  top: 0;
  width: 100%; /* Full width */
  height: 100%; /* Full height */
  overflow: auto; /* Enable scroll if needed */
  background-color: rgb(0,0,0); /* Fallback color */
  background-color: rgba(0,0,0,0.4); /* Black w/ opacity */
}

/* Modal Content */
.rsvpmodal-content {
  position: relative;
  margin: auto;
  padding: 0;
  width: <?php echo esc_attr($rsvpmail_list_rsvpmodal_css['width']); ?>;
  box-shadow: 0 4px 8px 0 rgba(0,0,0,0.2),0 6px 20px 0 rgba(0,0,0,0.19);
  -webkit-animation-name: animatetop;
  -webkit-animation-duration: 0.4s;
  animation-name: animatetop;
  animation-duration: 0.4s;
  max-width: 100%;
  box-sizing: border-box;
}

/* Add Animation */
@-webkit-keyframes animatetop {
  from {top:-300px; opacity:0} 
  to {top:0; opacity:1}
}

@keyframes animatetop {
  from {top:-300px; opacity:0}
  to {top:0; opacity:1}
}

/* The Close Button */
.close {
  color: white;
  float: right;
  font-size: 28px;
  font-weight: bold;
}

.close:hover,
.close:focus {
  color: #000;
  text-decoration: none;
  cursor: pointer;
}

.rsvpmodal-header {
<?php echo wp_kses_post($header); ?>
}

.rsvpmodal-body {
	<?php echo wp_kses_post($body); ?>
}

.rsvpmodal-footer {
<?php echo wp_kses_post($footer); ?>
}

/* Mobile responsiveness - Tablets and below (768px and smaller) */
@media screen and (max-width: 768px) {
  .rsvpmodal {
    padding-top: 20px !important;
  }
  
  .rsvpmodal-content {
    width: 90% !important;
    margin: 20px auto !important;
  }
}

/* Small mobile phones (480px and smaller) */
@media screen and (max-width: 480px) {
  .rsvpmodal {
    padding-top: 10px !important;
  }
  
  .rsvpmodal-content {
    width: 95% !important;
    margin: 10px auto !important;
  }
  
  .close {
    font-size: 24px;
  }
  
  .rsvpmodal-header {
    padding: 8px !important;
  }
  
  .rsvpmodal-body {
    padding: 8px !important;
  }
  
  .rsvpmodal-footer {
    padding: 8px !important;
  }
}

/* Extra small phones (under 360px) */
@media screen and (max-width: 360px) {
  .rsvpmodal-content {
    width: 98% !important;
    margin: 5px auto !important;
  }
  
  .close {
    font-size: 20px;
  }
}

<?php echo wp_kses_post($additional); ?>
</style>
<?php
}

function get_rsvpmail_list_rsvpmodal_content() {
	$options = get_option('rsvpmail_list_rsvpmodal_content');
	if(!is_array($options))
		$options = array('title' => 'Join Our Mailing List', 'footer_text' => 'Stay informed!');
	return $options;
}

function rsvpmail_list_rsvpmodal($atts=array()) {
  $options = get_option('rsvpmail_list_rsvpmodal_content');
  if(!is_array($options)) {
    $options = array('title' => 'Join Our Mailing List', 'footer_text' => 'Stay informed!');
  }
  $title = isset($options['title']) ? $options['title'] : 'Join Our Mailing List';
  $footer_text = isset($options['footer_text']) ? $options['footer_text'] : 'Stay informed!';
  ?>
</div></div>
<!-- The Modal -->
<div id="myModal" 
     class="rsvpmodal"
     data-rsvp-modal="true"
     data-rsvp-modal-delay="5000"
     data-rsvp-modal-cookie="rsvpmail"
     data-rsvp-modal-close-selector=".close">

  <!-- Modal content -->
  <div class="rsvpmodal-content">
    <div class="rsvpmodal-header">
      <span class="close">&times;</span>
      <h3><?php echo esc_html($title); ?></h3>
    </div>
    <div class="rsvpmodal-body">
      <?php echo dcarr_kses_with_inline_script(rsvpmail_signup_form()); ?>
    </div>
    <div class="rsvpmodal-footer">
      <p><?php echo wp_kses_post($footer_text); ?></p>
    </div>
  </div>

</div>
<?php
}

add_action('wp_footer','rsvpmail_show_cookies');

function rsvpmail_show_cookies() {
	if(isset($_GET['cookie'])) {
		echo '<div style="background-color: #fff;">';
		print_r($_COOKIE);
		echo '</div>';
	}
}

function rsvpmail_replace_email_placeholder($html, $email) {
	$html = str_replace('*|EMAIL|*',$email,$html); // any references outside of a query string
	return $html;
}

function rsvpmail_contains_email($email) {
	$test = preg_match ("/\b[A-z0-9][\w.-]*@[A-z0-9][\w\-\.]+\.[A-z0-9]{2,6}\b/", $email, $match);
	if($test)
		return $match[0];
	else
		return false;
}

add_shortcode('rsvpmail_archive','rsvpmail_archive');

function rsvpmail_archive($atts) {
global $wpdb, $rsvp_options;
$output = '';
$date_format = isset($atts['date_format']) ? $atts['date_format'] : $rsvp_options['long_date'];
$sql = "SELECT * FROM $wpdb->posts JOIN $wpdb->postmeta ON $wpdb->posts.ID = $wpdb->postmeta.post_id WHERE post_status='publish' AND meta_key='rsvpmail_last_hash' ORDER BY ID DESC";
$results = $wpdb->get_results($sql);
//$output .= $sql .' results '. var_export($results,true);
if($results) {
	$output .= '<ul>';
	foreach($results as $row) {
		$output .= sprintf('<li><span class="rsvpmail_archive_date">%s</span> <span class="rsvpmail_archive_subject"><a href="%s">%s</a></span></li>',rsvpmaker_date($date_format,rsvpmaker_strtotime($row->post_date)),esc_url(get_permalink($row->ID)),$row->post_title);
	}
	$output .= '</ul>';
}
return $output;
}

function get_rsvpemail_from_settings() {
	$from = get_option('rsvpemail_from_settings', array());
	$chimp = get_option('chimp', array());
	if(!is_array($from))
		$from = array();
	if(!is_array($chimp))
		$chimp = array();
	$migrate_keys = array('email-from', 'email-name', 'company', 'mailing_address');
	$defaults = array(
		'email-from' => get_option('admin_email'),
		'email-name' => get_option('blogname'),
		'mailing_address' => get_option('mailing_address', ''),
		'company' => get_bloginfo('name'),
	);
	$needs_update = false;

	foreach($migrate_keys as $key) {
		if(empty($from[$key]) && !empty($chimp[$key])) {
			$from[$key] = sanitize_text_field($chimp[$key]);
			$needs_update = true;
		}
	}

	foreach($defaults as $key => $value) {
		if(empty($from[$key])) {
			$from[$key] = sanitize_text_field($value);
			$needs_update = true;
		}
	}

	if($needs_update)
		update_option('rsvpemail_from_settings',$from);

	return $from;
}

function update_rsvpemail_from_settings($from) {
	$current = get_rsvpemail_from_settings();
	$allowed = array('email-from', 'email-name', 'company', 'mailing_address', 'rsvpmail_list_rsvpmodal_on');
	foreach($allowed as $name) {
		if(isset($from[$name])) {
			if($name === 'rsvpmail_list_rsvpmodal_on') {
				$current[$name] = (bool) $from[$name];
			} else {
				$current[$name] = sanitize_text_field($from[$name]);
			}
		}
	}
	update_option('rsvpemail_from_settings',$current);
}

function get_rsvpemail_from_settings_option($key) {
	$settings = get_rsvpemail_from_settings();
	return isset($settings[$key]) ? $settings[$key] : false;
}

function rsvpemail_from_settings() {
if(isset($_POST['rsvpemail_from_settings']) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION )) {
	update_rsvpemail_from_settings($_POST['rsvpemail_from_settings']);
}
?>
</div>
<h3 id="newsletter-from">Newsletter Addressing</h3>
<p>
<?php
$from_options = get_rsvpemail_from_settings();
 esc_html_e("These apply to any of the supported email distriution methods.",'rsvpmaker');?></p>			
<p><?php  esc_html_e('Email or ReplyTo Address for Sender','rsvpmaker');?>:<br> 
	<input type="text" name="rsvpemail_from_settings[email-from]" id="email-from" value="<?php if(isset($from_options["email-from"])) echo esc_attr($from_options["email-from"]); ?>" />
</p>
<p><?php  esc_html_e('Email Name','rsvpmaker');?>: <br>
	<input type="text" name="rsvpemail_from_settings[email-name]" id="email-name" value="<?php if(isset($from_options["email-name"])) echo esc_attr($from_options["email-name"]); ?>" />
</p>
<p><?php  esc_html_e('Company','rsvpmaker');?>: <br>
	<input type="text" name="rsvpemail_from_settings[company]" id="company" value="<?php if(isset($from_options["company"])) echo esc_attr($from_options["company"]); ?>" />
</p>
<p><?php  esc_html_e('Mailing Address','rsvpmaker');?>:<br> 
	<input type="text" name="rsvpemail_from_settings[mailing_address]" id="mailing_address" value="<?php if(isset($from_options["mailing_address"])) echo esc_attr($from_options["mailing_address"]); ?>" />
	<br><em>Providing a physical mailing address is recommended for compliance with mailing list regulations.</em>
</p>
<?php
}

function rsvpmaker_YouTubeEmailFormat($youtubelink) {
	$id = '1234';
	$is_shorts = false;

	if(preg_match('#youtube\.com/shorts/([A-Za-z0-9_-]{6,})#i',$youtubelink,$m)) {
		$id = $m[1];
		$is_shorts = true;
	}
	elseif(preg_match('#youtu\.be/([A-Za-z0-9_-]{6,})#i',$youtubelink,$m)) {
		$id = $m[1];
	}
	elseif(preg_match('#[\?&]v=([A-Za-z0-9_-]{6,})#i',$youtubelink,$m)) {
		$id = $m[1];
	}

	$src = rsvpmail_youtube_preview_image($id, $is_shorts);
	if($src) { // successfully created image
		// Shorts are tall, so keep max-width slightly narrower than standard 16:9 videos
		$max_width = $is_shorts ? 320 : 560; 
		return '<figure class="wp-block-image aligncenter size-large is-resized" style="margin:0 auto; max-width:'.$max_width.'px;"><a href="'.esc_url($youtubelink).'" style="display:block; width:100%;"><img src="'.esc_url($src).'" style="width:100%; max-width:'.$max_width.'px; height:auto; display:block; border:0;" /></a></figure>';
	} else { // placeholder
		$placeholder_width = $is_shorts ? 320 : 560;
		$placeholder_height = $is_shorts ? 560 : 315;
		$placeholder_padding = $is_shorts ? 245 : 120;
		$placeholder_margin = $is_shorts ? -245 : -120;
		return '<!-- wp:rsvpmaker/youtube-email {"youtubelink":"'.$youtubelink.'","isShorts":'.($is_shorts ? 'true' : 'false').'} -->
    <div><a href="'.esc_url($youtubelink).'" style="display:block;margin-left:auto;margin-right:auto;max-width:'.$placeholder_width.'px;width:100%;height:'.$placeholder_height.'px;text-align:center;padding-top:'.$placeholder_padding.'px;margin-bottom:'.$placeholder_margin.'px;background-size:contain;background-repeat:no-repeat;overflow:hidden;text-decoration:none;background-image:url(https://img.youtube.com/vi/'.$id.'/hqdefault.jpg)"><img class="youtube-email-icon" style="object-fit:contain;max-width:100%;max-height:100%;opacity:0.6" src="'.esc_url(plugins_url('rsvpmaker/images/youtube-button-100px.png')).'"/></a></div>
    <!-- /wp:rsvpmaker/youtube-email -->';
	}
}

function rsvpmail_youtube_preview_image($id, $is_shorts = false) {
    $up = wp_upload_dir();
    $youtube_dir = trailingslashit($up['basedir']) . 'youtube-thumbnails';
    if(!is_dir($youtube_dir) && !wp_mkdir_p($youtube_dir))
        return '';

    $cache_suffix = $is_shorts ? '-shorts-v2' : '-v2'; // Changed suffix to clear old low-res cached files
    $filename = 'youtube-' . $id . $cache_suffix . '.jpg';
    $combined_file = trailingslashit($youtube_dir) . $filename;
    $combined_url = trailingslashit($up['baseurl']) . 'youtube-thumbnails/' . $filename;
    if(file_exists($combined_file)) {
        if(filesize($combined_file) > 1024)
            return $combined_url . '?t=' . filemtime($combined_file);
        @unlink($combined_file);
    }

    $thumbnail_qualities = array('maxresdefault', 'sddefault', 'hqdefault', 'mqdefault');
    $thumbnail_bytes = '';
    foreach($thumbnail_qualities as $quality) {
        $thumbnail_url = 'https://img.youtube.com/vi/' . $id . '/' . $quality . '.jpg';
        $response = wp_remote_get($thumbnail_url, array('timeout' => 20));
        if(is_wp_error($response))
            continue;
        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        // Check for valid image and ensure YouTube didn't return its 120x90 placeholder error image
        if(($code >= 200) && ($code < 300) && !empty($body) && strlen($body) > 1000) {
            $thumbnail_bytes = $body;
            break;
        }
    }

    if(empty($thumbnail_bytes))
        return '';

    $dest = @imagecreatefromstring($thumbnail_bytes);
    if(!$dest)
        return '';

    $dest_width = imagesx($dest);
    $dest_height = imagesy($dest);

    if($is_shorts && $dest_width > 0 && $dest_height > 0) {
        // Double resolution for high DPI email clients (560x1000 instead of 280x500)
        $target_width = 560;
        $target_height = 1000;
        $target_ratio = $target_width / $target_height;
        $source_ratio = $dest_width / $dest_height;

        if($source_ratio > $target_ratio) {
            $crop_width = (int) round($dest_height * $target_ratio);
            $crop_height = $dest_height;
            $crop_x = (int) round(($dest_width - $crop_width) / 2);
            $crop_y = 0;
        }
        else {
            $crop_width = $dest_width;
            $crop_height = (int) round($dest_width / $target_ratio);
            $crop_x = 0;
            $crop_y = (int) round(($dest_height - $crop_height) / 2);
        }

        $portrait = imagecreatetruecolor($target_width, $target_height);
        if($portrait) {
            imagecopyresampled($portrait, $dest, 0, 0, $crop_x, $crop_y, $target_width, $target_height, $crop_width, $crop_height);
            imagedestroy($dest);
            $dest = $portrait;
        }
    }

    $play_button_path = plugin_dir_path(__FILE__) . 'images/youtube-button-100px.png';
    $src = file_exists($play_button_path) ? @imagecreatefrompng($play_button_path) : false;
    if($src) {
        $final_width = imagesx($dest);
        $final_height = imagesy($dest);
        $button_width = 100;
        $button_height = 70;
        
        // Dynamically center play button based on generated image dimensions
        $xpos = (int) round(($final_width / 2) - ($button_width / 2));
        $ypos = (int) round(($final_height / 2) - ($button_height / 2));
        rsvpmaker_imagecopymerge_alpha($dest, $src, $xpos, $ypos, 0, 0, $button_width, $button_height, 80);
        imagedestroy($src);
    }

    // Increased JPEG quality to 90 for cleaner text/play button borders
    $saved = imagejpeg($dest, $combined_file, 90);
    imagedestroy($dest);
    if(!$saved || !file_exists($combined_file))
        return '';

    return $combined_url . '?t=' . filemtime($combined_file);
}

function rsvpmaker_imagecopymerge_alpha($dst_im, $src_im, $dst_x, $dst_y, $src_x, $src_y, $src_w, $src_h, $pct){
	$cut = imagecreatetruecolor($src_w, $src_h);
	imagecopy($cut, $dst_im, 0, 0, $dst_x, $dst_y, $src_w, $src_h);
	imagecopy($cut, $src_im, 0, 0, $src_x, $src_y, $src_w, $src_h);
	imagecopymerge($dst_im, $cut, $dst_x, $dst_y, 0, 0, $src_w, $src_h, $pct);
} 

//todo - blocks to be inserted must be validated to avoid editor errors
//add_action('admin_init','rsvpmail_patterns');


function rsvpmail_post_excerpt($post, $pcount = 5) {
	$content = $post->post_content;
	if(strpos($content,'<!-- wp:more -->')) {
		$parts = explode('<!-- wp:more -->',$content);
		// error_log('content before more tag for ' . $post->post_title);
		$excerpt = $parts[0];
	}
	elseif('rsvpmaker' == $post->post_type) {
		// error_log('call to rsvpmaker_excerpt_body for ' . $post->post_title);
		$excerpt = rsvpmaker_excerpt_body($post);
	}
	else {
		$paragraphs = explode('<!-- /wp:paragraph -->',$content);
		$paragraphs = array_slice($paragraphs,0,$pcount);
		$excerpt = implode('<!-- /wp:paragraph -->',$paragraphs).'<!-- /wp:paragraph -->';
		// error_log('array slice paragraphs for ' . $post->post_title);
	}
	$excerpt .= rsvpemail_readmore_button(get_permalink($post->ID),$post->ID);
	return $excerpt;
}

function rsvpmaker_email_cover_image_url_from_block($block, $post_id = 0) {
	if(!is_array($block))
		return '';
	$attrs = (isset($block['attrs']) && is_array($block['attrs'])) ? $block['attrs'] : array();

	if(!empty($attrs['useFeaturedImage']) && !empty($post_id)) {
		$featured = get_the_post_thumbnail_url((int) $post_id, 'full');
		if(!empty($featured))
			return $featured;
	}

	if(!empty($attrs['id'])) {
		$attachment_url = wp_get_attachment_image_url((int) $attrs['id'], 'full');
		if(!empty($attachment_url))
			return $attachment_url;
	}

	if(!empty($attrs['url']))
		return $attrs['url'];

	$inner_html = empty($block['innerHTML']) ? '' : (string) $block['innerHTML'];
	if($inner_html && preg_match('/<img[^>]*class="[^"]*wp-block-cover__image-background[^"]*"[^>]*src="([^"]+)"/i', $inner_html, $m))
		return trim($m[1]);

	return '';
}

function rsvpmaker_email_cover_inner_content_from_html($inner_html) {
	$inner_html = (string) $inner_html;
	if(empty(trim($inner_html)))
		return '';

	$inner_html = preg_replace('/<span[^>]*class="[^"]*wp-block-cover__background[^"]*"[^>]*><\/span>/i', '', $inner_html);
	$inner_html = preg_replace('/<img[^>]*class="[^"]*wp-block-cover__image-background[^"]*"[^>]*>/i', '', $inner_html);
	if(preg_match('/<div[^>]*class="[^"]*wp-block-cover__inner-container[^"]*"[^>]*>(.*?)<\/div>/is', $inner_html, $m))
		$inner_html = $m[1];

	return trim((string) $inner_html);
}

function rsvpmaker_email_strip_cover_color_classes($class_name) {
	$class_name = trim((string) $class_name);
	if('' === $class_name)
		return '';
	$classes = preg_split('/\s+/', $class_name, -1, PREG_SPLIT_NO_EMPTY);
	if(!is_array($classes) || empty($classes))
		return '';
	$kept = array();
	foreach($classes as $class) {
		$class = trim($class);
		if('' === $class)
			continue;
		if('has-text-color' === $class || 'has-background' === $class)
			continue;
		if(preg_match('/^has\-[a-z0-9\-]+\-(color|background-color|gradient-background)$/i', $class))
			continue;
		$kept[] = $class;
	}
	return implode(' ', $kept);
}

function rsvpmaker_email_scrub_cover_style_array($style_array) {
	if(!is_array($style_array))
		return $style_array;
	$remove_keys = array(
		'color',
		'background',
		'backgroundcolor',
		'background-image',
		'background-size',
		'background-position',
		'background-repeat',
	);
	foreach($style_array as $key => $value) {
		$key_lc = strtolower((string) $key);
		if(in_array($key_lc, $remove_keys, true)) {
			unset($style_array[$key]);
			continue;
		}
		if(is_array($value))
			$style_array[$key] = rsvpmaker_email_scrub_cover_style_array($value);
	}
	return $style_array;
}

function rsvpmaker_email_scrub_cover_inner_html($html) {
	$html = (string) $html;
	if('' === trim($html))
		return $html;
	$html = preg_replace_callback('/class\s*=\s*"([^"]*)"/i', function($m) {
		$stripped = rsvpmaker_email_strip_cover_color_classes($m[1]);
		if('' === $stripped)
			return '';
		return 'class="'.esc_attr($stripped).'"';
	}, $html);
	$html = preg_replace_callback('/class\s*=\s*\'([^\']*)\'/i', function($m) {
		$stripped = rsvpmaker_email_strip_cover_color_classes($m[1]);
		if('' === $stripped)
			return '';
		return 'class="'.esc_attr($stripped).'"';
	}, $html);
	$html = preg_replace_callback('/style\s*=\s*"([^"]*)"/i', function($m) {
		$stripped = rsvpmaker_email_strip_style_properties($m[1], array('color','background','background-color','background-image','background-size','background-position','background-repeat'));
		if('' === trim($stripped))
			return '';
		return 'style="'.esc_attr($stripped).'"';
	}, $html);
	$html = preg_replace_callback('/style\s*=\s*\'([^\']*)\'/i', function($m) {
		$stripped = rsvpmaker_email_strip_style_properties($m[1], array('color','background','background-color','background-image','background-size','background-position','background-repeat'));
		if('' === trim($stripped))
			return '';
		return 'style="'.esc_attr($stripped).'"';
	}, $html);
	return preg_replace('/\s{2,}/', ' ', trim($html));
}

function rsvpmaker_email_scrub_cover_inner_block($block) {
	if(!is_array($block))
		return $block;
	if(!isset($block['attrs']) || !is_array($block['attrs']))
		$block['attrs'] = array();

	if(isset($block['attrs']['className'])) {
		$class_name = rsvpmaker_email_strip_cover_color_classes($block['attrs']['className']);
		if('' === $class_name)
			unset($block['attrs']['className']);
		else
			$block['attrs']['className'] = $class_name;
	}

	if(isset($block['attrs']['textColor']))
		unset($block['attrs']['textColor']);
	if(isset($block['attrs']['backgroundColor']))
		unset($block['attrs']['backgroundColor']);
	if(isset($block['attrs']['gradient']))
		unset($block['attrs']['gradient']);

	if(isset($block['attrs']['style'])) {
		if(is_string($block['attrs']['style'])) {
			$block['attrs']['style'] = rsvpmaker_email_strip_style_properties($block['attrs']['style'], array('color','background','background-color','background-image','background-size','background-position','background-repeat'));
		}
		elseif(is_array($block['attrs']['style'])) {
			$block['attrs']['style'] = rsvpmaker_email_scrub_cover_style_array($block['attrs']['style']);
		}
	}

	if(isset($block['innerHTML']) && is_string($block['innerHTML']))
		$block['innerHTML'] = rsvpmaker_email_scrub_cover_inner_html($block['innerHTML']);

	if(isset($block['innerContent']) && is_array($block['innerContent'])) {
		foreach($block['innerContent'] as $index => $chunk) {
			if(is_string($chunk))
				$block['innerContent'][$index] = rsvpmaker_email_scrub_cover_inner_html($chunk);
		}
	}

	if(!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
		foreach($block['innerBlocks'] as $index => $child_block)
			$block['innerBlocks'][$index] = rsvpmaker_email_scrub_cover_inner_block($child_block);
	}

	return $block;
}

function rsvpmaker_email_cover_to_blocks($block, $post_id = 0) {
	$replacement = array();
	$image_url = rsvpmaker_email_cover_image_url_from_block($block, $post_id);
	if(!empty($image_url)) {
		$image_url_escaped = esc_url($image_url);
		$image_html = '<figure class="wp-block-image size-full"><img src="'.$image_url_escaped.'" alt="" /></figure>';
		$replacement[] = array(
			'blockName' => 'core/image',
			'attrs' => array(
				'url' => $image_url,
				'sizeSlug' => 'full',
				'linkDestination' => 'none',
			),
			'innerBlocks' => array(),
			'innerHTML' => $image_html,
			'innerContent' => array($image_html),
		);
	}

	$inner_blocks = array();
	if(!empty($block['innerBlocks']) && is_array($block['innerBlocks']))
		$inner_blocks = rsvpmaker_email_rewrite_cover_blocks($block['innerBlocks'], $post_id);

	if(!empty($inner_blocks)) {
		foreach($inner_blocks as $inner_block)
			$replacement[] = rsvpmaker_email_scrub_cover_inner_block($inner_block);
	}
	else {
		$inner_html = empty($block['innerHTML']) ? '' : rsvpmaker_email_cover_inner_content_from_html($block['innerHTML']);
		$inner_html = rsvpmaker_email_scrub_cover_inner_html($inner_html);
		if(!empty($inner_html)) {
			$replacement[] = array(
				'blockName' => 'core/html',
				'attrs' => array(),
				'innerBlocks' => array(),
				'innerHTML' => $inner_html,
				'innerContent' => array($inner_html),
			);
		}
	}

	return $replacement;
}

function rsvpmaker_email_rewrite_cover_blocks($blocks, $post_id = 0) {
	if(empty($blocks) || !is_array($blocks))
		return array();
	$rebuilt = array();
	foreach($blocks as $block) {
		if(!is_array($block))
			continue;
		$block_name = empty($block['blockName']) ? '' : $block['blockName'];
		if('core/cover' === $block_name) {
			$cover_blocks = rsvpmaker_email_cover_to_blocks($block, $post_id);
			foreach($cover_blocks as $cover_block)
				$rebuilt[] = $cover_block;
			continue;
		}

		if(!empty($block['innerBlocks']) && is_array($block['innerBlocks']))
			$block['innerBlocks'] = rsvpmaker_email_rewrite_cover_blocks($block['innerBlocks'], $post_id);
		$rebuilt[] = $block;
	}
	return $rebuilt;
}

function rsvpmail_post_format($epost) {
    global $post, $rsvp_options, $email_context;
    $backup = $post;
    $post = $epost;
    $email_context = true;

    if (isset($_REQUEST['excerpt'])) {
		if('rsvpmaker' == $post->post_type)
			$content = sprintf('<!-- wp:paragraph -->
%s
<!-- /wp:paragraph -->', rsvpmaker_excerpt_body($post));
		else
			$content = sprintf('<!-- wp:paragraph -->
<p>%s</p>
<!-- /wp:paragraph -->', get_the_excerpt($epost));
	$content .= "\n".rsvpemail_readmore_button(get_permalink($epost->ID), $epost->ID);
    } else {
        $content = $post->post_content;
        $parts = preg_split('/<!--[wp:\s]*more/', $content);
        if (!empty($parts[1])) {
            $content = $parts[0] . rsvpemail_readmore_button(get_permalink($epost->ID), $epost->ID);
        }   
    }

    if ('rsvpmaker' == $epost->post_type) {
        $rsvp_on = (bool) get_post_meta($epost->ID, '_rsvp_on', true);
		$content = str_replace('<!-- wp:rsvpmaker/rsvpdateblock /-->', '',$content); //remove any embedded reference to dynamic date block
        $content = rsvp_date_block_email($epost->ID) . $content; // add email specific version of static date block
        if ($rsvp_on) {
            $content .= get_rsvp_link($epost->ID);
        }
    }

	if(strpos($content, '<!-- wp:cover') !== false || strpos($content, 'wp-block-cover') !== false) {
		$content_blocks = parse_blocks($content);
		$content_blocks = rsvpmaker_email_rewrite_cover_blocks($content_blocks, $epost->ID);
		$content = serialize_blocks($content_blocks);
	}

    // Properly wrap heading and content inside a valid Block Group structure
    $title_link = esc_url(get_permalink($post->ID));
    $title_text =  esc_html($epost->post_title);

    $formatted_content  = '<!-- wp:group {"layout":{"type":"constrained"}} -->';
    $formatted_content .= '<div class="wp-block-group">';
    $formatted_content .= '<!-- wp:heading {"level":2} -->';
    $formatted_content .= '<h2 class="wp-block-heading"><a class="headline-link" href="' . $title_link . '">' . $title_text . '</a></h2>';
    $formatted_content .= '<!-- /wp:heading -->';
    $formatted_content .= $content;
    $formatted_content .= '</div>';
    $formatted_content .= '<!-- /wp:group -->';

	//fix embedded buttons
	$formatted_content = str_replace('<!-- wp:rsvpmaker/button -->', '', $formatted_content);
	$formatted_content = str_replace('<!-- /wp:rsvpmaker/button -->', '', $formatted_content);
	$formatted_content = str_replace('"#rsvpnow', '"'.get_permalink($post->ID).'#rsvpnow"', $formatted_content);

	$formatted_content = apply_filters('rsvpmail_post_format', $formatted_content, $post);
	//$formatted_content = do_blocks($formatted_content);

    $post = $backup;
    return $formatted_content;
}

function rsvpemail_readmore_button ($link, $post_id = 0) {
	$link .= '#more-'.$post_id;
	$readmore = get_option('rsvpmail_button_label');
	if(empty($readmore))
		$readmore =  esc_html__( 'Read More','rsvpmaker');
	return '<!-- wp:buttons -->
	<div class="wp-block-buttons"><!-- wp:button {"style":{"color":{"background":"#00008b"}}} -->
	<div class="wp-block-button"><a class="wp-block-button__link has-background wp-element-button" href="'.$link.'" style="background-color:#00008b">'.$readmore.'</a></div>
	<!-- /wp:button --></div>
	<!-- /wp:buttons -->'."\n\n";
}

// Restored for cross-plugin compatibility.
function rsvpmaker_mailchimp_init() {
$chimp_options = get_option('chimp',array());
if(empty($chimp_options["chimp-key"]))
	return;
$apikey = $chimp_options["chimp-key"];
return new MailChimpRSVP($apikey);
}


// Migrated from rsvpmaker-plugabble.php
function rsvpmaker_get_confirmation_options( $post_id = 0, $documents = array() ) {

	global $post;

	if ( isset( $post->ID ) ) {

		$post_id = $post->ID;
	}

	$output = '';

	$confirm = rsvp_get_confirm( $post_id, true );

	$output = sprintf( '<h3 id="confirmation">%s</h3>',  esc_html__( 'Confirmation Message', 'rsvpmaker' ) );

	$output .= $confirm->post_content;

	foreach ( $documents as $d ) {

		$id = $d['id'];

		if ( ( $id == 'edit_confirm' ) || ( $id == 'customize_confirmation' ) ) {

			$output .= sprintf( '<p><a href="%s">Edit: %s</a></p>', esc_attr( $d['href'] ),  esc_html( $d['title'] ) );
		}
	}

	if ( ( empty( $_GET['page'] ) || $_GET['page'] != 'rsvp_reminders' ) ) {
		$output              .= sprintf( '<p><a href="%s" target="_blank">Create / Edit Reminders</a></p>', esc_url(admin_url( 'edit.php?post_type=rsvpmaker&page=rsvp_reminders&message_type=confirmation&post_id=' . $post_id )) );
		$payment_confirmation = (int) get_post_meta( $post_id, 'payment_confirmation_message', true );
		if ( empty( $payment_confirmation ) || empty( get_post( $payment_confirmation ) ) ) {
				$add_payment_conf = esc_url(admin_url( 'edit.php?title=Payment%20Confirmation&post_type=rsvpmaker&page=rsvpmaker_details&rsvpcz=payment_confirmation_message&post_id=' . $post_id ));
				$output          .= sprintf( '<p><a href="%s">%s</a></p>', $add_payment_conf,  esc_html__( 'Add Payment Confirmation Message' ) );
		} else {
			$output .= sprintf( '<p><a href="%s">%s</a></p>', esc_url(admin_url( 'post.php?post=' . $payment_confirmation . '&action=edit' )),  esc_html__( 'Edit Payment Confirmation Message' ) );
		}
	}

	$output = '<div style="max-width: 800px">' . $output . '</div>';

	return $output;

}

function rsvpmaker_lookup_copy_email_send( $event, $row ) {
	global $rsvp_options;

	$event = (int) $event;
	if ( empty( $event ) || empty( $row->id ) || empty( $row->email ) ) {
		return false;
	}

	$event_post = get_post( $event );
	if ( empty( $event_post ) ) {
		return false;
	}

	$copy_link = add_query_arg(
		array(
			'e'    => $row->email,
			'copy' => (int) $row->id,
			't'    => time(),
			'k'    => rsvpmaker_update_key( (int) $row->id, (int) $row->event ),
		),
		get_permalink( $event )
	) . '#rsvpnow';

	$mail['to'] = $row->email;
	$mail['from'] = empty( $rsvp_options['rsvp_to'] ) ? get_option( 'admin_email' ) : $rsvp_options['rsvp_to'];
	$mail['fromname'] = get_bloginfo( 'name' );
	$mail['subject'] = sprintf(  esc_html__( 'Your RSVP lookup link for %s', 'rsvpmaker' ), wp_specialchars_decode( get_the_title( $event ), ENT_QUOTES ) );
	$mail['html'] = sprintf(
		'<p>%s</p><p><a href="%s">%s</a></p><p>%s</p>',
		 esc_html__( 'Use this secure link to copy details from your previous RSVP into this form.', 'rsvpmaker' ),
		esc_url( $copy_link ),
		 esc_html__( 'Copy Previous RSVP Details', 'rsvpmaker' ),
		 esc_html__( 'If you did not request this link, you can ignore this email.', 'rsvpmaker' )
	);

	rsvpmailer( $mail );
	return true;
}

function rsvpmaker_lookup_update_email_send( $event, $row ) {
	global $rsvp_options;

	$event = (int) $event;
	if ( empty( $event ) || empty( $row->id ) || empty( $row->email ) ) {
		return false;
	}

	$event_post = get_post( $event );
	if ( empty( $event_post ) ) {
		return false;
	}

	$update_link = add_query_arg(
		array(
			'e'      => $row->email,
			'update' => (int) $row->id,
			't'      => time(),
			'k'      => rsvpmaker_update_key( (int) $row->id, $event ),
		),
		get_permalink( $event )
	) . '#rsvpnow';

	$mail['to'] = $row->email;
	$mail['from'] = empty( $rsvp_options['rsvp_to'] ) ? get_option( 'admin_email' ) : $rsvp_options['rsvp_to'];
	$mail['fromname'] = get_bloginfo( 'name' );
	$mail['subject'] = sprintf(  esc_html__( 'Your RSVP update link for %s', 'rsvpmaker' ), wp_specialchars_decode( get_the_title( $event ), ENT_QUOTES ) );
	$mail['html'] = sprintf(
		'<p>%s</p><p><a href="%s">%s</a></p><p>%s</p>',
		  esc_html__( 'Use this secure link to review or update your RSVP registration.', 'rsvpmaker' ),
		esc_url( $update_link ),
		  esc_html__( 'Update RSVP Registration', 'rsvpmaker' ),
		  esc_html__( 'If you did not request this link, you can ignore this email.', 'rsvpmaker' )
	);

	rsvpmailer( $mail );
	return true;
}

function ajax_rsvp_email_lookup( $email, $event, $send_requested = false ) {

	if ( ! rsvpmail_contains_email( $email ) ) {
		return '<div class="previous_rsvp_prompt_note">' .  esc_html__( 'Please enter a valid email address.', 'rsvpmaker' ) . '</div>';
	}

	global $wpdb;

	$wpdb->show_errors();

	// Exact match only: LIKE wildcards (% and _) must never let a visitor probe for addresses.
	$email = trim( $email );

	$sql = $wpdb->prepare(
		'SELECT * FROM ' . $wpdb->prefix . 'rsvpmaker WHERE LOWER(email) = LOWER(%s) AND event=%d AND master_rsvp=0 ORDER BY id DESC',
		$email,
		$event
	);

	$row = $wpdb->get_row( $sql );

	$sql_any = $wpdb->prepare(
		'SELECT * FROM ' . $wpdb->prefix . 'rsvpmaker WHERE LOWER(email) = LOWER(%s) AND master_rsvp=0 ORDER BY id DESC',
		$email
	);

	$any_row = $wpdb->get_row( $sql_any );

	if ( ! $send_requested ) {
		if ( ! empty( $row ) || ! empty( $any_row ) ) {
			return '<div class="previous_rsvp_prompt_note previous_rsvp_lookup_offer">' .  esc_html__( 'We found a previous RSVP for this email. Should we send you a secure link to retrieve your details?', 'rsvpmaker' ) . ' <button type="button" class="rsvp_lookup_send_yes">' .  esc_html__( 'Yes', 'rsvpmaker' ) . '</button> <button type="button" class="rsvp_lookup_send_no">' .  esc_html__( 'No', 'rsvpmaker' ) . '</button></div>';
		}

		return '';
	}

	if ( ! empty( $row ) ) {
		$throttle_key = 'rsvpmaker_lookup_mail_update_' . md5( strtolower( trim( $row->email ) ) . '|' . (int) $event );
		if ( ! get_transient( $throttle_key ) ) {
			$sent = rsvpmaker_lookup_update_email_send( $event, $row );
			if ( $sent ) {
				set_transient( $throttle_key, 1, 5 * MINUTE_IN_SECONDS );
			}
		}

		return '<div class="previous_rsvp_prompt_note">' .  esc_html__( 'Check your inbox for a secure link you can use to fill this form with details you\'ve provided previously.', 'rsvpmaker' ) . '</div>';
	}

	if ( ! empty( $any_row ) ) {
		$throttle_key = 'rsvpmaker_lookup_mail_copy_' . md5( strtolower( trim( $any_row->email ) ) . '|' . (int) $event );
		if ( ! get_transient( $throttle_key ) ) {
			$sent = rsvpmaker_lookup_copy_email_send( $event, $any_row );
			if ( $sent ) {
				set_transient( $throttle_key, 1, 5 * MINUTE_IN_SECONDS );
			}
		}

		return '<div class="previous_rsvp_prompt_note">' .  esc_html__( 'Check your inbox for a secure link you can use to fill this form with details you\'ve provided previously.', 'rsvpmaker' ) . '</div>';
	}

	return '<div class="previous_rsvp_prompt_note">' .  esc_html__( 'No registration associated with that email address was found.', 'rsvpmaker' ) . '</div>';

}

function rsvpmaker_capture_email( $rsvp ) {
	// placeholder function, may be overriden to sign person up for email list
	// or use this action, triggered by email_list_ok parameter in form
	if ( isset( $rsvp['email_list_ok'] ) && $rsvp['email_list_ok'] ) {
		do_action( 'rsvpmaker_email_list_okay', $rsvp );
	}
}

function rsvp_notifications( $rsvp, $rsvp_to, $subject, $message, $rsvp_confirm = '' ) {

		include_once 'rsvpmaker-ical.php';

		global $post;

		$message = wpautop( $message );

		$mail['html'] = $rsvp_confirm . "\n\n" . $message;

		global $rsvp_options;

		$mail['to'] = $rsvp_to;

		$mail['from'] = $rsvp['email'];

		$mail['fromname'] = $rsvp['first'] . ' ' . $rsvp['last'];

		$mail['subject'] = $subject;

		rsvpmaker_tx_email( $post, $mail );

		if ( isset( $post->ID ) ) { // not for replay
			$mail['ical'] = rsvpmaker_to_ical_email( $post->ID, $rsvp_to, $rsvp['email'] );
			$event_title = get_the_title($post->ID);
			$dateblock = rsvp_date_block_email( $post->ID );
			$mail['html'] = '<h1>'. esc_html($event_title).'</h1>'."\n".$dateblock."\n".$mail['html'];	
		}

		$mail['to'] = $rsvp['email'];

		$mail['from'] = $rsvp_to;

		$mail['fromname'] = get_bloginfo( 'name' );

		$mail['subject'] = 'Confirming ' . $subject;

		rsvpmaker_tx_email( $post, $mail );

	}

function rsvp_reminder_activation() {

	if ( isset( $_GET['autorenew'] ) ) {

		rsvpautorenew_test();
	}

	if ( ! wp_next_scheduled( 'rsvp_daily_reminder_event' ) ) {

		$hour = 12 - get_option( 'gmt_offset' );

		$t = rsvpmaker_mktime( $hour, 0, 0, date( 'n' ), date( 'j' ), date( 'Y' ) );

		wp_schedule_event( current_time( 'timestamp' ), 'daily', 'rsvp_daily_reminder_event' );

	}

	if(rsvpmaker_postmark_is_active())
		return; //we don't want to start rsvpmaker_relay_init_hook

	$active = get_option( 'rsvpmaker_discussion_active' );

	// if stalled, restart email queue process

	if ( $active && ! wp_next_scheduled( 'rsvpmaker_relay_init_hook' ) && !rsvpmaker_postmark_is_live() ) {
		wp_schedule_event( time(), 'doubleminute', 'rsvpmaker_relay_init_hook' );
	}

}

function rsvp_daily_reminder() {
		delete_transient('rsvpmakerdates');//no longer used
		rsvpautorenew_test(); // also check for templates that autorenew
		cleanup_rsvpmaker_child_documents(); // delete form and confirmation messages
		rsvpmaker_reminders_nudge(); // make sure events with reminders set are in cron
		rsvpmaker_consistency_check();

		global $wpdb;

		global $rsvp_options;

		$today = rsvpmaker_date( 'Y-m-d' );

		$sql = $wpdb->prepare("SELECT * FROM %i WHERE `meta_key` LIKE '_rsvp_reminder' AND `meta_value`=%s",$wpdb->postmeta,$today);

		if ( $reminders = $wpdb->get_results( $sql ) ) {

			foreach ( $reminders as $reminder ) {

				$post_id = $reminder->post_id;

				$q = "p=$post_id&post_type=rsvpmaker";

				echo "Post ". esc_html($post_id)." is scheduled for a reminder ". esc_html($q)."<br />";

				global $post;

				query_posts( $q );

				global $wp_query;

				// treat as single, display rsvp button, not form

				$wp_query->is_single = false;

				the_post();

				if ( $post->post_title ) {

					$event_title = $post->post_title;

					ob_start();

					echo '<h1>';

					the_title();

					echo "</h1>\n<div>\n";

					the_content();

					echo "\n</div>\n";

					$event = ob_get_clean();

					$rsvpto = get_post_meta( $post_id, '_rsvp_to', true );

					$sql = $wpdb->prepare("SELECT * FROM %i WHERE event=%d AND yesno=1",$wpdb->prefix . "rsvpmaker", $post_id);

					$rsvps = $wpdb->get_results( $sql, ARRAY_A );

					if ( $rsvps ) {

						foreach ( $rsvps as $row ) {

							$notify = $row['email'];

							$row['yesno'] = ( $row['yesno'] ) ? 'YES' : 'NO';

							$notification = '<p>' .  esc_html__( 'This is an automated reminder that we have you on the RSVP list for the event shown below. If your plans have changed, you can update your response by clicking on the RSVP button again.', 'rsvpmaker' ) . '</p>';

							$notification .= '<h3>' .  esc_html( $row['yesno'] . ' ' . $row['first'] . ' ' . $row['last'] . ' ' . $row['email'] );

							if ( $row['guestof'] ) {

								$notification .=  esc_html( ' (' .  esc_html__( 'guest of', 'rsvpmaker' ) . ' ' . $row['guestof'] . ')' );
							}

							$notification .= "</h3>\n";

							$notification .= '<p>';

							if ( $row['details'] ) {

								$details = unserialize( $row['details'] );

								if ( is_array( $details ) ) {

									foreach ( $details as $name => $value ) {

										if ( $value ) {

											$notification .=  esc_html( "$name: $value" ) . '<br />';

										}
									}
								}
							}

							if ( $row['note'] ) {

								$notification .= ' note: ' . wp_kses_post( nl2br( $row['note'] ) ) . '<br />';
							}

							$t = rsvpmaker_strtotime( $row['timestamp'] );

							$notification .= 'posted: ' . rsvpmaker_date( $rsvp_options['short_date'], $t );

							$notification .= '</p>';

							$notification .= "<h3>Event Details</h3>\n" . rsvpmail_replace_email_placeholder( $event, $notify);

							$notification = wp_kses_post( $notification );

							echo "Notification for ". esc_html($notify)."<br />".wp_kses_post($notification);

							$subject = '=?UTF-8?B?' . base64_encode(  esc_html__( 'Event Reminder for', 'rsvpmaker' ) . ' ' . $event_title ) . '?=';

							if ( isset( $rsvp_options['smtp'] ) && ! empty( $rsvp_options['smtp'] ) ) {

								$mail['subject'] =  esc_html__( 'Event Reminder for', 'rsvpmaker' ) . ' ' . $event_title;

								$mail['html'] = $notification;

								$mail['to'] = $notify;

								$mail['from'] = $rsvp_to;

								$mail['fromname'] = get_bloginfo( 'name' );

								rsvpmailer( $mail );

							} else {

								$subject = '=?UTF-8?B?' . base64_encode(  esc_html__( 'Event Reminder for', 'rsvpmaker' ) . ' ' . $event_title ) . '?=';

								mail( $notify, $subject, $notification, "From: $rsvpto\nContent-Type: text/html; charset=UTF-8" );

							}
						}
					}
				}
			}
		} else {
			echo 'none found';
		}

}

function rsvpmaker_extract_email() {

global $wpdb;
$inchimp = '';
if(isset($_POST["emails"]) && wp_verify_nonce( isset( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ RSVPMAKER_NONCE_FIELD ] ) ) : '', RSVPMAKER_NONCE_ACTION ) )
	{

$chimp_options = get_option('chimp');

$apikey = $chimp_options["chimp-key"];
$listId = $chimp_options["chimp-list"];
$guestlist = $wpdb->prefix . 'rsvpmaker_guest_email';
$inguest = [];

	preg_match_all ("/\b[A-z0-9][\w.-]*@[A-z0-9][\w\-\.]+\.[A-z0-9]{2,6}\b/", wp_kses_post($_POST["emails"]), $emails);
	$emails = $emails[0];
	foreach($emails as $email)
		{
			$email = strtolower($email);
			$unique[$email] = $email;
		}
	sort($unique);
	foreach($unique as $email)
		{
		$email = strtolower($email);
		if(!empty($_POST["in_guestlist"])) {
			$sql = $wpdb->prepare( "SELECT email FROM %i WHERE LOWER(email) = LOWER(%s)", $guestlist, $email );
			$in = $wpdb->get_var( $sql );
			if($in)
				{
				$inguest[] = $email;
				continue;
				}
		}

		if(!empty($_POST["in_mailchimp"]))
			{
			$hash = md5($email);
			if(!isset($MailChimp) && !empty($apikey))
				$MailChimp = new MailChimpRSVP($apikey);
			$member = $MailChimp->get("/lists/".$listId."/members/".$hash);
			if(!empty($member["id"]) )
				{
				$inchimp .= "\n<br />$email";
				continue;
				}
			}
		echo "\n<br />". esc_html($email);
		}
if($inchimp)
	echo "<h3>In MailChimp</h3>".wp_kses_post($inchimp);
if(!empty($inguest))
	echo "<h3>In Guest List</h3>" . wp_kses_post(implode("\n<br />", $inguest));
	}

rsvpmaker_admin_heading( esc_html__( 'Extract Email Addresses','rsvpmaker'),__FUNCTION__); ?>
<p><?php  esc_html_e('You can enter an disorganized list of emails mixed in with other text, and this utility will extract just the email addresses.','rsvpmaker');?></p>
<form id="form1" name="form1" method="post" action="<?php echo esc_url( admin_url('edit.php?post_type=rsvpemail&page=rsvpmaker_extract_email') ); ?>">
<?php wp_nonce_field( RSVPMAKER_NONCE_ACTION, RSVPMAKER_NONCE_FIELD ); ?>
  <p>
    <textarea name="emails" id="emails" cols="45" rows="5"></textarea>
  </p>
  <p><?php  esc_html_e('Filter out emails that','rsvpmaker');?>:</p>
  <p>
    <input name="in_guestlist" type="checkbox" id="in_guestlist"  />
  <?php  esc_html_e('Are On the Built-in Email List','rsvpmaker');?></p>
  <p>
  <p>
    <input name="in_mailchimp" type="checkbox" id="in_mailchimp"  />
  <?php  esc_html_e('Are Registered in MailChimp','rsvpmaker');?></p>
  <p>
    <input type="submit" name="button" id="button" value="Submit" />
  </p>
</form>
<?php

}

/**
 * Resend receipt email for an RSVP entry from admin
 * Called from RSVP Report screen when admin clicks "Resend Receipt"
 * 
 * @param int $rsvp_id The RSVP entry ID
 * @return void
 */
function rsvpmaker_admin_resend_receipt( $rsvp_id ) {
	global $wpdb, $post, $rsvp_options;
	
	$rsvp_id = intval( $rsvp_id );
	
	// Get the RSVP entry
	$rsvp = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d", $wpdb->prefix . 'rsvpmaker', $rsvp_id ) );
	
	if ( ! $rsvp ) {
		wp_die( 'RSVP entry not found' );
	}
	
	// Get the event
	$post = get_post( $rsvp->event );
	
	if ( ! $post ) {
		wp_die( 'Event not found' );
	}
	
	// Check if sending confirmation emails is enabled for this event
	$send_confirmation = get_post_meta( $post->ID, '_rsvp_rsvpmaker_send_confirmation_email', true );
	
	if ( ! $send_confirmation ) {
		wp_die( 'Confirmation emails are not enabled for this event' );
	}
	
	// Load email templates
	$templates = get_rsvpmaker_notification_templates();
	$rsvp_to = get_post_meta( $post->ID, '_rsvp_to', true );
	$rsvp_to_array = explode( ",", $rsvp_to );
	
	// Build the confirmation message
	$rsvpdata = unserialize( $rsvp->details );
	if ( empty( $rsvpdata['rsvptitle'] ) ) {
		$rsvpdata['rsvptitle'] = get_the_title( $rsvp->event );
	}
	if ( empty( $rsvpdata['rsvpdate'] ) ) {
		$rsvpdata['rsvpdate'] = get_rsvp_date( $rsvp->event, 'long_date' );
	} elseif ( strpos( $rsvpdata['rsvpdate'], ':' ) ) {
		$rsvpdata['rsvpdate'] = rsvpmaker_date( $rsvp_options['long_date'], rsvpmaker_strtotime( $rsvpdata['rsvpdate'] ) );
	}
	
	$details = rsvpmaker_guestparty( $rsvp_id, true );
	
	// Build confirmation message
	$rsvpdata['rsvpmessage'] = '';
	$message_id = get_post_meta( $post->ID, '_rsvp_confirm', true );
	if ( $message_id ) {
		$message_post = get_post( $message_id );
		$rsvpdata['rsvpmessage'] .= rsvpmaker_email_html( $message_post->post_content ) . "\n\n";
	}
	
	// Use confirmation template
	$notification_subject = $templates['confirmation']['subject'];
	foreach ( $rsvpdata as $field => $value ) {
		$notification_subject = str_replace( '[' . $field . ']', $value, $notification_subject );
	}
	
	$notification_body = $templates['confirmation']['body'];
	foreach ( $rsvpdata as $field => $value ) {
		$notification_body = str_replace( '[' . $field . ']', $value, $notification_body );
	}
	$notification_body = str_replace( '[rsvpdetails]', $details, $notification_body );
	
	// Add receipt link
	$receipt_code = get_post_meta( $post->ID, 'rsvpmaker_receipt_' . $rsvp_id, true );
	if ( ! $receipt_code ) {
		$receipt_code = wp_generate_password( 20, false, false );
		update_post_meta( $post->ID, 'rsvpmaker_receipt_' . $rsvp_id, $receipt_code );
	}
	$receipt_link = sprintf( '<p><a href="%s">%s</a></p>', esc_url(add_query_arg( array( 'rsvp_receipt' => $rsvp_id, 'receipt' => $receipt_code, 't' => time() ), get_permalink( $post->ID ) )),  esc_html__( 'Print Receipt', 'rsvpmaker' ) );
	$notification_body = $receipt_link . $notification_body;
	
	// Add RSVP update link
	$rsvp_options['rsvplink'] = get_rsvp_link( $rsvp->event, false, $rsvp->email, $rsvp->id );
	$rsvpupdate_link = preg_replace( '/#rsvpnow">[^<]+/', '#rsvpnow">' . $rsvp_options['update_rsvp'], $rsvp_options['rsvplink'] );
	if ( ! empty( $rsvp->fee_total ) ) {
		$rsvpupdate_link .= '<p><em>' .  esc_html__( 'Updating your RSVP will recalculate your total. Previous payments are credited, and any new balance due will be shown before payment.', 'rsvpmaker' ) . '</em></p>';
	}
	$notification_body = str_replace( '[rsvpupdate]', $rsvpupdate_link, $notification_body );
	$notification_body = rsvpmaker_email_html( $notification_body );
	
	// Prepare email
	$mail = array();
	$mail['to'] = $rsvp->email;
	if ( ! empty( $rsvp->first ) ) {
		$mail['toname'] = $rsvp->first . ' ' . $rsvp->last;
	}
	$mail['from'] = $rsvp_to_array[0];
	$mail['fromname'] = get_bloginfo( 'name' );
	$mail['subject'] = str_replace( "[rsvpyesno]", '', $notification_subject );
	$mail['html'] = wpautop( $notification_body );
	
	// Include iCal if available
	if ( function_exists( 'rsvpmaker_to_ical_email' ) ) {
		$mail['ical'] = rsvpmaker_to_ical_email( $post->ID, $rsvp_to, $rsvp->email );
	}
	
	// Send the email
	rsvpmaker_tx_email( $post, $mail );

	$mail['subject'] .= ' (Copy)';
	$mail['to'] = $rsvp_to_array[0];
	$mail['from'] = $rsvp->email;
	$mail['fromname'] = get_bloginfo( 'name' );
	if(isset($mail['ical']))
		unset( $mail['ical'] );
	rsvpmaker_tx_email( $post, $mail );
	
	// Show success message
	printf( '<div class="notice notice-success"><p>%s</p></div>',  esc_html( sprintf(  esc_html__( 'Receipt resent to %s %s (%s)', 'rsvpmaker' ), $rsvp->first, $rsvp->last, $rsvp->email ) ) );
}

