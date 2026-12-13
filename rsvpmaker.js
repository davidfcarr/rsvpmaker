const submissionForm = document.querySelector('#rsvpmaker_submission[data-rsvpmaker-submission="1"]');
if (submissionForm) {
	const submissionTime = submissionForm.querySelector('#time');
	const submissionEndTime = submissionForm.querySelector('#endtime');
	if (submissionTime && submissionEndTime) {
		submissionTime.addEventListener('change', function() {
			const time = submissionTime.value;
			if (!time) {
				return;
			}
			const date = new Date('2000-01-01T' + time);
			date.setTime(date.getTime() + (60 * 60 * 1000));
			submissionEndTime.value = date.toLocaleTimeString('en-GB');
		});
	}
	if (typeof tinymce !== 'undefined' && tinymce.init) {
		const documentBaseUrl = submissionForm.getAttribute('data-document-base-url') || '';
		tinymce.init(
			{
				selector: '#rsvpmaker_submission_description.rsvpmaker-submission-editor',
				plugins: 'link',
				block_formats: 'Paragraph=p',
				menu: {
					format: { title: 'Format', items: 'bold italic | removeformat' },
					style_formats: [
						{ title: 'Inline', items: [
							{ title: 'Bold', format: 'bold' },
							{ title: 'Italic', format: 'italic' },
						] },
					],
				},
				toolbar: 'bold italic link',
				relative_urls: false,
				remove_script_host: false,
				document_base_url: documentBaseUrl,
			}
		);
	}
}

const contactForm = document.querySelector('#rsvpmaker_contact_form[data-contact-url]');
if (contactForm) {
	const sendData = async function() {
		if (window.rsvpmakerRecaptchaV3Refresh) {
			await window.rsvpmakerRecaptchaV3Refresh();
		}
		const formData = new FormData(contactForm);
		const contactUrl = contactForm.getAttribute('data-contact-url');
		try {
			const response = await fetch(
				contactUrl,
				{
					method: 'POST',
					body: formData,
				}
			);
			const json = await response.json();
			if (json.purchase_link) {
				contactForm.innerHTML += '<div style="color:green;border: thin solid red; padding: 15px; margin: 15px;"><a href="' + json.purchase_link + '">Pay Now</a></div>';
				location.assign(json.purchase_link);
				return;
			}
			if (json.no_note) {
				contactForm.innerHTML += '<div style="color:red;border: thin solid red; padding: 15px; margin: 15px;">Note field left blank</div>';
			}
			if (json.sending) {
				contactForm.innerHTML = '<div style="color:green;border: thin solid green; padding: 15px; margin: 15px;">Sent</div>';
			}
			if (json.error) {
				contactForm.innerHTML += '<div style="color:red;border: thin solid red; padding: 15px; margin: 15px;">' + json.error + '</div>';
			}
		} catch (e) {
			console.error(e);
		}
	};
	contactForm.addEventListener(
		'submit',
		function(event) {
			if (!contactForm.checkValidity()) {
				contactForm.reportValidity();
				return;
			}
			event.preventDefault();
			sendData();
		}
	);
}

function detectTimezone( select ) {
	var tzstring = '';
	if (typeof jstz !== 'undefined' && jstz.determine) {
		try {
			tzstring = jstz.determine().name();
		} catch (e) {}
	}
	if (!tzstring && typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
		try {
			tzstring = Intl.DateTimeFormat().resolvedOptions().timeZone;
		} catch (e) {}
	}
	if (!tzstring || !select) {
		return;
	}
	var found = false;
	for (var i = 0; i < select.options.length; i++) {
		if (select.options[i].value === tzstring) {
			select.value = tzstring;
			found = true;
			break;
		}
	}
	if (!found) {
		var option = new Option(tzstring, tzstring, true, true);
		select.insertBefore(option, select.firstChild);
	}
}

function rsvpmakerLoadScriptOnce(src, scriptId) {
	if (!src) {
		return Promise.resolve();
	}
	if (scriptId) {
		const existing = document.getElementById(scriptId);
		if (existing) {
			const existingSrc = existing.getAttribute('src') || '';
			if (existingSrc === src) {
				return Promise.resolve();
			}
			existing.remove();
		}
	}
	return new Promise(function(resolve, reject) {
		const script = document.createElement('script');
		if (scriptId) {
			script.id = scriptId;
		}
		script.src = src;
		script.async = true;
		script.onload = function() { resolve(); };
		script.onerror = function() { reject(new Error('Failed to load script: ' + src)); };
		document.head.appendChild(script);
	});
}

function rsvpmakerInitPayPalButtonsIn(containerRoot) {
	const root = containerRoot || document;
	const paypalContainer = root.querySelector('[data-paypal-button]');
	if (!paypalContainer) {
		return Promise.resolve();
	}
	if (typeof initializePayPalButtons === 'function') {
		initializePayPalButtons();
		return Promise.resolve();
	}
	const sdkUrl = paypalContainer.getAttribute('data-paypal-sdk-url');
	const initUrl = paypalContainer.getAttribute('data-paypal-init-url');
	const sdkScriptId = 'rsvpmaker-paypal-sdk-runtime';
	const initScriptId = 'rsvpmaker-paypal-button-runtime';
	return rsvpmakerLoadScriptOnce(sdkUrl, sdkScriptId)
		.then(function() {
			return rsvpmakerLoadScriptOnce(initUrl, initScriptId);
		});
}

const tzselect = document.querySelector('select[data-rsvpmaker-detect-timezone="1"]');
if (tzselect) {
	detectTimezone(tzselect);
}

jQuery( document ).ready(
	function($) {
		$.ajaxSetup(
			{
				headers: {
					'X-WP-Nonce': rsvpmaker_rest.nonce,
				}
			}
		);
		rsvpmakerInitPayPalButtonsIn(document).catch(function(e) {
			console.error(e);
		});
/** Begin form js */
if($('#rsvpformvars')) {
	const hide = $('#rsvpformvars').attr('hide');
	const events_to_add = $('#rsvpformvars').attr('events_to_add');
	const options = $('#rsvpformvars').attr('options');
	const is_admin = $('#rsvpformvars').attr('is_admin');
	const is_front_end = (String(is_admin) !== '1');
	const email_lookup = $('#rsvpformvars').attr('email_lookup');
	let guestcount = parseInt($('#guestcount').val());
	$('.multieventhide').hide();
	$('#rsvp_more_events_click').click(
		() => {
			$('.multieventhide').show();
		}
	);
	$('#coupon_field').hide();
	$('#coupon_field_add').click(() => {$('#coupon_field').show(); $('#coupon_field_prompt').hide(); });

	$('#guest_count_pricing select').change(function() {
	  //reset hidden fields
	  $('#rsvpform input').prop( "disabled", false );
	  $('#rsvpform select').prop( "disabled", false );
	  $('#rsvpform div').show();
	  $('#rsvpform p').show();
	  var pricechoice = $(this).val();
	  //alert( "Price choice" + hide[pricechoice] );
	  var hideit = hide[pricechoice];
	  $.each(hideit, function( index, value ) {
	  //alert( index + ": " + value );
	  $('div.'+value).hide();
	  $('p.'+value).hide();
	  $('.'+value).prop( "disabled", true );
	});

	});
	var max_guests = parseInt($('#max_guests').val(),10);
	let first;
	let last;
	var blank = $('#guest_blank_template').html();
	$('#guest_blank_template').remove();
	let newcount;
	let guestline = '';
	$('#people_in_party').change(function(event){
		first = $('#first').val();
		last = $('#last').val();
		$('#rsvphost').html('# 1 '+first+' '+last);
		newcount = parseInt($('#people_in_party').val());
		if(newcount < 1)
			return;
		if(is_front_end && !Number.isNaN(max_guests) && (newcount > max_guests))
		{
		$('#guest_section').append('<p><em>Guest limit reached</em></p>');
		return;
		}
		if(newcount > guestcount) {
			while(guestcount < newcount) {
			guestcount++;
			guestline = '<div class="guest_blank" id="guest_blank_'+guestcount+'">' +
				blank.replace(/\[2\]/g,'['+guestcount+']').replace('###',guestcount).replace(/\[first\][^\>]+value="/,'$&Guest '+guestcount).replace(/\[last\][^\>]+value="/,'$&'+last) +
				'</div>';
			$('#guest_section').append(guestline);
			}
		}
		else if (newcount < guestcount) {
			for(guestcount; guestcount > newcount; guestcount--) {
			$('#guest_blank_'+guestcount).remove();
			}
		}
	});

	if(hide)
	{
	  var pricechoice = $("#guest_count_pricing select").val();
	  var hideit = hide[pricechoice];
	  $.each(hideit, function( index, value ) {
	  //alert( index + ": " + value );
	  $('div.'+value).hide();
	  $('p.'+value).hide();
	  $('.'+value).prop( "disabled", true );
	});
	}

		jQuery("#rsvpform").submit(async function(event) {
		if(is_front_end && !Number.isNaN(max_guests) && (max_guests > 0))
			{
			var partycount = 1;
			jQuery('input[name^="guest[first]"]').each(function() {
				if(jQuery(this).val().trim() !== '')
					partycount++;
			});
			if(partycount > max_guests)
				{
				jQuery("#jqerror").html('<' +'div class="rsvp_validation_error">Guest limit reached. Maximum party size is ' + max_guests + '.<' +'/div>');
				return false;
				}
			}
		var leftblank = '';
		var required = jQuery("#required").val();
		var required_fields = required.split(',');
		$.each(required_fields, function( index, value ) {
			if(value == 'privacy_consent')
				{
				if(!jQuery('#privacy_consent:checked').val())
				leftblank = leftblank + '<' + 'div class="rsvp_missing">privacy policy consent checkbox<' +'/div>';				
				}
			else if(jQuery("#"+value).val() === '') leftblank = leftblank + '<' + 'div class="rsvp_missing">'+value+'<' +'/div>';
		});
		if(leftblank != '')
			{
			jQuery("#jqerror").html('<' +'div class="rsvp_validation_error">' + "Required fields left blank:\n" + leftblank + ''+'<' +'/div>');
			return false;
			}
		if (!is_front_end || jQuery('input[name="replay_rsvp"]').length) {
			return true;
		}
		event.preventDefault();
		const submitButton = jQuery('#rsvpsubmit');
		if (submitButton.data('submitting')) {
			return false;
		}
		submitButton.data('submitting', true);
		submitButton.prop('disabled', true);
		if (window.rsvpmakerRecaptchaV3Refresh) {
			await window.rsvpmakerRecaptchaV3Refresh();
		}
		const formData = new FormData(this);
		formData.append('rsvpmaker_rest_submit', '1');
		const submitUrl = rsvpmaker_rest.rest_url + 'rsvpmaker/v1/rsvp_submit';
		try {
			const response = await fetch(
				submitUrl,
				{
					method: 'POST',
					body: formData,
					credentials: 'same-origin',
				}
			);
			const payload = await response.json();
			if (!response.ok || !payload.success) {
				const message = payload.message ? payload.message : (payload.error ? payload.error : 'Unable to save registration.');
				throw new Error(message);
			}
			if (payload.confirmation_html) {
				jQuery('#rsvpconfirm').remove();
				jQuery('#rsvpsection').before(payload.confirmation_html);
				const insertedConfirmation = document.getElementById('rsvpconfirm');
				rsvpmakerInitPayPalButtonsIn(insertedConfirmation).catch(function(e) {
					console.error(e);
				});
				if (payload.state_url && window.history && window.history.replaceState) {
					window.history.replaceState({}, '', payload.state_url);
				}
				jQuery('#rsvpsection').hide();
				if (insertedConfirmation && insertedConfirmation.scrollIntoView) {
					insertedConfirmation.scrollIntoView({ behavior: 'smooth', block: 'start' });
				}
			}
			if (payload.rsvp_id) {
				jQuery('#rsvp_id').val(payload.rsvp_id);
			}
		} catch (error) {
			const message = (error && error.message) ? error.message : 'Unable to save registration.';
			jQuery("#jqerror").html('<' +'div class="rsvp_validation_error">' + message + '<' +'/div>');
		} finally {
			submitButton.data('submitting', false);
			submitButton.prop('disabled', false);
		}
		return false;
	});

	// Inline lookup flow: auto-check for matching RSVP, then ask before sending lookup email.
	var searchRequest = null;
	var lookupTimer = null;
	var lastLookupEmail = '';
	var mailformat = /^\w+([\.-]?\w+)*@\w+([\.-]?\w+)*(\.\w{2,3})+$/;

	function renderLookupResponse(targetSelector, response, showNotFound) {
		if(!response) {
			if(showNotFound) {
				$(targetSelector).html('<div style="border: medium solid gray; padding: 5px; background-color:#fff; color: gray;">No registration associated with that email address was found for this event.</div>');
			}
			else {
				$(targetSelector).html('');
			}
			return;
		}
		$(targetSelector).html('<div style="border: medium solid gray; padding: 5px; background-color:#fff; color: gray;">'+response+'</div>');
	}

	function runEmailLookup(value, targetSelector, showNotFound, sendLookupMail) {
		if (!value || !value.match(mailformat)) {
			if(showNotFound) {
				$(targetSelector).html('<div style="border: medium solid red; padding: 5px; background-color:#fff; color: red;">Please enter a valid email address.</div>');
			}
			return;
		}
		if (searchRequest != null) {
			searchRequest.abort();
		}
		var data = {
			'email_search': value,
			'send_lookup_mail': sendLookupMail ? 1 : 0,
		};
		const timelord = document.getElementById('timelord');
		const tl = (timelord) ? timelord.value : '';
		const rsvp_id = document.getElementById('rsvp_id');
		const rsvp_id_val = (rsvp_id) ? rsvp_id.value.trim() : 0;
		if (email_lookup.includes('wp-json')) {
			searchRequest = jQuery.get(email_lookup, data, function(response) {
				renderLookupResponse(targetSelector, response, showNotFound);
			});
		}
	}

	$(document).on('click', '.rsvp_lookup_send_yes', function(event) {
		event.preventDefault();
		runEmailLookup($('#email').val(), '#rsvp_email_lookup', true, true);
	});

	$(document).on('click', '.rsvp_lookup_send_no', function(event) {
		event.preventDefault();
		$('#rsvp_email_lookup').html('<div style="border: medium solid gray; padding: 5px; background-color:#fff; color: gray;">Okay. We will not send a lookup email.</div>');
	});

	$('#email').on('input blur change', function () {
		var value = $(this).val();
		if (!value || !value.match(mailformat)) {
			lastLookupEmail = '';
			$('#rsvp_email_lookup').html('');
			return;
		}
		if (value === lastLookupEmail) {
			return;
		}
		if (lookupTimer) {
			clearTimeout(lookupTimer);
		}
		lookupTimer = setTimeout(function() {
			lastLookupEmail = value;
			runEmailLookup(value, '#rsvp_email_lookup', false, false);
		}, 350);
	});
}
/** end form js */
		$('.wp-block-rsvpmaker-formfield input').change( function () {
			let v = $(this).val();
			let h = v.includes('//');
			if(h) {
				v = v.replace(/[a-z]{0,8}:{0,1}\/\//,'');
				$(this).val(v);	
			}
		});

		$( '.rsvpmaker-schedule-detail' ).hide();
		$( '.rsvpmaker-schedule-button' ).click(
			function( event ) {
				var button_id = $( this ).attr( 'id' );
				var more_id   = button_id.replace( 'button','detail' );
				$( '#' + button_id ).hide();
				$( '#' + more_id ).show();
			}
		);
		$( '.wp-block-rsvpmaker-countdown' ).each(
			function () {
				var event_id     = $( this ).attr( 'event_id' );
				var countdown_id = $( this ).attr( 'id' );
				if (event_id == '') {
					var parts = countdown_id.split( '-' );
					if (parts[1]) {
						event_id = parts[1];
					}
				}
				if (event_id == '') {
					return;
				}
				let apiurl = rsvpmaker_rest.rest_url + 'rsvpmaker/v1/time_and_zone/' + event_id;
				jQuery.get(
					apiurl,
					null,
					function(response) {
						let t = parseInt( response );
						if (Number.isNaN( t )) {
							$( '#' + countdown_id ).html( 'Event not found' );
							return;
						}
						let interval = setInterval(
							function() {
								var now      = new Date().getTime();
								var distance = t - now;
								var days     = Math.floor( distance / (1000 * 60 * 60 * 24) );
								var hours    = Math.floor( (distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60) );
								var hpad     = (hours < 10) ? '0' : '';
								var minutes  = Math.floor( (distance % (1000 * 60 * 60)) / (1000 * 60) );
								var mpad     = (minutes < 10) ? '0' : '';
								var seconds  = Math.floor( (distance % (1000 * 60)) / 1000 );
								var spad     = (seconds < 10) ? '0' : '';
								if (distance < 0) {
									clearInterval( interval );
									days           = hours = minutes = seconds = '00';
									let display    = $( '#' + countdown_id ).attr( 'expiration_display' );
									let message    = $( '#' + countdown_id ).attr( 'expiration_message' );
									let expiration = '';
									if ((display == 'stoppedclock') || display == 'clockmessage') {
										expiration = '<div class="countdowndigits-line"><div class="countdowndigits countdowndays">' + days + '</div> <span class="countdowndayslabel">days</span> <div class="countdowndigits countdownhours">' + hours + '</div><span class="countdownspacer">:</span><div class="countdowndigits countdownminutes">' + minutes + '</div><span class="countdownspacer">:</span><div class="countdowndigits countdownseconds">' + seconds + '</div></div>';
									}
									if ((display == 'message') || display == 'clockmessage') {
										expiration = expiration + '<p class="countdown_expiration_message">' + message + '</p>';
									}
									$( '#' + countdown_id ).html( expiration );
								} else {
									$( '#' + countdown_id ).html( '<div class="countdowndigits-line"><div class="countdowndigits countdowndays">' + days + '</div> <span class="countdowndayslabel">days</span> <div class="countdowndigits countdownhours">' + hpad + hours + '</div><span class="countdownspacer">:</span><div class="countdowndigits countdownminutes">' + mpad + minutes + '</div><span class="countdownspacer">:</span><div class="countdowndigits countdownseconds">' + spad + seconds + '</div></div>' );
								}
							},
							1000
						);
					}
				);
			}
		);
		$( '.timezone_on' ).click(
			function () {
				var utc      = $( this ).attr( 'utc' );
				var target   = $( this ).attr( 'target' );
				var newtz    = target.replace( 'timezone_converted','tz_convert_to' );
				var event_tz = $( this ).attr( 'event_tz' );
				if (event_tz == '') {
					  return;
				}
				var localdate = new Date( utc );

				localstring = localdate.toString();

				$( '#' + target ).html( localstring );
				var match = localstring.match( /\(([^)]+)/ );
				$( this ).attr( 'event_tz','' );// so it won't run twice
				$( '#' + newtz ).html( 'Converting to ' + match[1] );
				var timeparts = utc.split( /T/ );
				var newtime;
				var timecount = 0;
				$( '.tz-convert, .tz-convert table tr td, .tz-table1 table tr td:first-child, .tz-table2 table tr td:nth-child(2), .tz-table3 table tr td:nth-child(3)' ).each(
					function () {
						celltime = this.innerHTML.replace( '&nbsp;',' ' );
						// if contains time but not more html
						if ((celltime.search( /\d:\d\d/ ) >= 0) && (celltime.search( '<' ) < 0)) {
							  timecount++;
							  newtime = timeparts[0] + ' ' + celltime + ' ' + event_tz;
							  ts      = Date.parse( newtime );
							if ( ! Number.isNaN( ts )) {
								localdate.setTime( ts );
								newtime        = localdate.toLocaleTimeString().replace( ':00 ',' ' );
								this.innerHTML = newtime;
								$( this ).css( 'font-weight','bold' );
							}
						}
		
						function detectTimezone(select) {
							let tzstring = '';
							if (typeof jstz !== 'undefined' && jstz.determine) {
								try {
									tzstring = jstz.determine().name();
								} catch (e) {}
							}
							if (!tzstring && typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
								try {
									tzstring = Intl.DateTimeFormat().resolvedOptions().timeZone;
								} catch (e) {}
							}
							if (!tzstring || !select) {
								return;
							}
							let found = false;
							for (let i = 0; i < select.options.length; i++) {
								if (select.options[i].value === tzstring) {
									select.value = tzstring;
									found = true;
									break;
								}
							}
							if (!found) {
								const option = new Option(tzstring, tzstring, true, true);
								select.insertBefore(option, select.firstChild);
							}
						}

						$('select[data-rsvpmaker-detect-timezone="1"]').each(
							function() {
								detectTimezone(this);
							}
						);

						$('.rsvpmaker-timezone-click').each(
							function() {
								const target = $(this).attr('data-timezone-target');
								if (target) {
									$('#' + target).trigger('click');
								}
							}
						);




					}
				); // end jquery



				var checkrow = true;
				$( '.tz-table1 table tr td:first-child, .tz-table2 table tr td:nth-child(2), .tz-table3 table tr td:nth-child(3)' ).each(
					function() {
						if (checkrow && (this.innerHTML != '') && (this.innerHTML.search( ':' ) < 0) ) { // if this looks like a column header
							this.innerHTML = '<strong>Your TZ</strong>';
						}
						checkrow = false;
					}
				);

				var data = {

					'action': 'rsvpmaker_localstring',

					'localstring': localstring,

					'timelord': rsvpmaker_rest.timelord,

				};

				jQuery.post(
					rsvpmaker_rest.ajaxurl,
					data,
					function(response) {

						$( '#' + target ).html( response );

					}
				);

			}
		);
		$( '.signed_up_ajax' ).each(
			function () {

				var post = $( this ).attr( 'post' );

				var data = {

					'event': post,
					'timelord': rsvpmaker_rest.timelord,

				};

				jQuery.get(
					rsvpmaker_rest.rest_url + 'rsvpmaker/v1/signed_up',
					data,
					function(response) {

						$( '#signed_up_' + post ).html( response );

					}
				);

			}
		);
		function flux_capacitor(tzstring = '', reveal = false) {
			$( '.tz_converter' ).each(
				function () {
					var id              = $( this ).attr( 'id' );
					var time            = $( this ).attr( 'data-time' );
					var end             = $( this ).attr( 'data-end' );
					var format          = $( this ).attr( 'data-format' );
					var post_id         = $( this ).attr( 'data-post_id' );
					var server_timezone = $( this ).attr( 'data-server_timezone' );
					var timezone_abbrev = $( this ).attr( 'data-timezone_abbrev' );
					var tz_url = $( this ).attr( 'data-tz_url' );
					var nofluxbutton = $( this ).attr( 'data-nofluxbutton' );
					var select          = {};
					console.log('tz id '+id);
					console.log(this);
					var fluxbutton      = {};
					if ( ! reveal ) {
						if ( nofluxbutton ) {
							console.log('nofluxbutton set for id '+id);
							return;
						}
						$( this ).css( 'display','inline-block' );
						fluxbutton[id]                = document.createElement( "A" );
						fluxbutton[id].innerHTML      = 'Show in My Time Zone';
						fluxbutton[id].href           = '#';
						fluxbutton[id].className      = 'tzbutton';
						fluxbutton[id].style.fontSize = 'small';
						document.getElementById( id ).appendChild( fluxbutton[id] );
						fluxbutton[id].addEventListener(
							'click',
							(event) => {
								event.preventDefault();
								flux_capacitor( tzstring, true );
							}
						);
						return;
					}
					var data = {
						'time' : time,
						'end' : end,
						'tzstring' : tzstring,
						'format' : format,
						'post_id' : post_id,
						'timezone_abbrev' : timezone_abbrev,
					};
					jQuery.post(
						rsvpmaker_rest.rest_url + 'rsvpmaker/v1/flux_capacitor',
						data,
						function(response) {
							console.log('flux capacitor id '+id);
							console.log(response.content);
							$( '#' + id ).html( response.content + ' ' );// + '<select class="timezone_options">'+response.tzoptions+'</select>');
							select[id]               = document.createElement( "SELECT" );
							select[id].innerHTML     = response.tzoptions;
							select[id].className     = 'tzselect';
							select[id].style.display = 'none';
							document.getElementById( id ).appendChild( select[id] );
							select[id].addEventListener(
								'change',
								(event) => {
									var tzstring = event.target.value;
									flux_capacitor( tzstring, true );
								}
							);
							fluxbutton[id]                = document.createElement( "A" );
							fluxbutton[id].innerHTML      = '<div>Switch Time Zone?</div>';
							fluxbutton[id].className      = 'tzswitch';
							fluxbutton[id].style.fontSize = 'small';
							document.getElementById( id ).appendChild( fluxbutton[id] );
							fluxbutton[id].addEventListener(
								'click',
								(event) => {
									event.preventDefault();
									select[id].style.display     = 'inline-block';
									select[id].style.marginLeft = '10px';
									fluxbutton[id].style.display = 'none';
								}
							);
						}
					);
				}
			);
		}
		var tz       = jstz.determine();
		var tzstring = tz.name();
		flux_capacitor( tzstring, true );

		var guestlist = '';
		function format_guestlist(guest) {

			if ( ! guest.first && !guest.last ) {
				return;
			}

			guestlist = guestlist.concat( '<h3>' + guest.first );

			if (guest.last) {

				guestlist = guestlist.concat( ' ' + guest.last );
			}

			guestlist = guestlist.concat( '</h3>\n' );

			if (guest.note) {

				guestlist = guestlist.concat( '<p>' + guest.note + '</p>' );
			}

		}

		function display_guestlist (post_id) {

			var url = rsvpmaker_rest.rsvpmaker_json_url + 'guestlist/' + post_id;

			fetch( url )

			.then(
				response => {
					return response.json()

				}
			)

			.then(
				data => {
                if (Array.isArray( data ))

                {

                    data.forEach( format_guestlist );

                    if (guestlist == '') {

                        guestlist = '<div>?</div>';
                    }

                    $( '#attendees-' + post_id ).html( guestlist );

                }
				}
			)

			.catch(
				err => {
                console.log( 'display_guestlist error',err );
                $( '#attendees-' + post_id ).html( 'Error fetching guestlist from ' + url );
				}
			);

		}
		
		$( ".rsvpmaker_show_attendees" ).click(
			function( event ) {

				var post_id = $( this ).attr( 'post_id' );

				guestlist = '';

				display_guestlist( post_id );

			}
		);

		const dropdowns = document.getElementsByClassName( "rsvpmaker_menu_dropdown" );
		if(dropdowns && dropdowns.length) {
			let inner;
			const uls = [];
			const inners = [];
			let index = 0;
			Array.prototype.filter.call(
				dropdowns,
				(dropdown, dropindex) => {
					if(dropdown.className.includes('rsvpmaker_menu_dropdown')) {
						index++;
						if(dropdown.className.includes('rsvpmaker_menu_type')) {
							const match = dropdown.className.match(/rsvpmaker_menu_type_([^\s]+)/);
							if(match && match[1]) {
								fetch(rsvpmaker_rest.rsvpmaker_json_url+'type/'+match[1]).then((response) => {
									return response.json(); 
								} ).then((json) => {
									inners.push('');
									if(Array.isArray(json))
									json.forEach(
										(event) => {
										if(event.types.includes('hide')) {
											return;
										}
											inners[inners.length - 1] += '<li class=" wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="'+event.permalink+'"><span class="wp-block-navigation-item__label">'+event.post_title+' - '+event.neatdate+'</span></a></li>';
										}
									);
								
									if(inners[inners.length - 1]) {
										Array.prototype.filter.call(
											dropdown.children,
											(child) => {
												if(child.nodeName == 'UL')
													child.innerHTML = child.innerHTML + inners[inners.length - 1];
										});						
									}											
								});
								
							}
						}
						else {
							fetch(rsvpmaker_rest.rsvpmaker_json_url+'future').then((response) => {
								return response.json(); 
							} ).then((json) => {
								inners.push('');
								let showmore = false;
								if(Array.isArray(json))
								json.forEach(
									(event, index) => {
										console.log('future event '+index, event);
										if(event.types.includes('hide')) {
											return;
										}
										if(index < 12)
											inners[inners.length - 1] += '<li class=" wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="'+event.permalink+'"><span class="wp-block-navigation-item__label">'+event.post_title+' - '+event.neatdate+'</span></a></li>';
										else
											showmore = true;
									}
								);

								if(showmore)
									inners[inners.length - 1] += '<li class=" wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="/rsvpmaker/page/2/"><span class="wp-block-navigation-item__label">More Events</span></a></li>';
								
								if(inners[inners.length - 1]) {
									Array.prototype.filter.call(
										dropdown.children,
										(child) => {
											if(child.nodeName == 'UL')
												child.innerHTML = child.innerHTML + inners[inners.length - 1];
									});						
								}											
			});

						}
					}
				}
			);
		}
		
	}
);

// end jquery

class RSVPJsonWidget {

	constructor(divid, url, limit, morelink = '') {

		this.el = document.getElementById( divid );

		this.url = url;

		this.limit = limit;

		this.morelink = morelink;

		let eventslist = '';

		fetch( url ).then(
			response => {
            return response.json()

			}
		)
		.then(
			data => {
            var showmorelink = false;
            if (Array.isArray( data )) {

                if (limit && (data.length >= limit)) {

                    data = data.slice( 0,limit );

                    showmorelink = true;

                }

                data.forEach(
                function (value, index, data) {

                    if ( ! value.datetime) {

                        return '';
                    }

                    var d = new Date( value.datetime );

                    eventslist = eventslist.concat( '<li class="rsvpmaker-widget-li"><span class="rsvpmaker-widget-title"><a href="' + value.guid + '">' + value.post_title + '</a></span> - <span class="rsvpmaker-widget-date">' + value.date + '</span></li>' );

                }
                );

            } else {
					this.el.innerHTML = 'None found: ' + data.code;
            }
				if (eventslist == '') {

					this.el.innerHTML = 'No event listings found';
				} else {

					if (showmorelink && (morelink != '')) {

						eventslist = eventslist.concat( '<li><a href="' + morelink + '">More events</a></li>' );
					}

					this.el.innerHTML = '<ul class="eventslist rsvpmakerjson">' + eventslist + '</ul>';

				}
			}
		)

		.catch(
			err => {
            this.el.innerHTML = 'Error fetching events from ' + this.url;
            console.log( err );
			}
		);

	}

}

function initRsvpJsonWidgets() {
	document.querySelectorAll('.rsvpmaker-json-widget[data-rsvpjson-url]').forEach(
		(widget) => {
			const id = widget.getAttribute('id');
			const url = widget.getAttribute('data-rsvpjson-url');
			if (!id || !url) {
				return;
			}
			const limitText = widget.getAttribute('data-rsvpjson-limit') || '0';
			const limit = parseInt(limitText, 10) || 0;
			const morelink = widget.getAttribute('data-rsvpjson-morelink') || '';
			new RSVPJsonWidget(id, url, limit, morelink);
		}
	);
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initRsvpJsonWidgets);
} else {
	initRsvpJsonWidgets();
}

const flexforms = document.querySelectorAll('.rsvpmaker-flexible-form');
flexforms.forEach(flexform => {
  flexform.addEventListener('submit', function handleClick(e) {
    e.preventDefault();
    // Create payload as new FormData object:
    const payload = new FormData(this);
	console.log('flexforms payload:', payload);
	fetch(rsvpmaker_rest.rest_url+'rsvpmaker/v1/flexform', {
		method: 'POST',
		body: payload,
		})
		.then(res => res.json())
		.then(data => showMessage(data))
	})	
});

function showMessage(data) {
	appslug = document.getElementById( 'appslug' ).value;
	console.log('appslug for message: '+appslug);
	document.getElementById( 'flexible-form-'+appslug ).innerHTML = '';
	document.getElementById( 'flexform-result-'+appslug ).innerHTML = data.message;
}

