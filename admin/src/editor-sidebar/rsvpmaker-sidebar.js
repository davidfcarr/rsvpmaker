import {useState, lazy, Suspense} from 'react';
const { subscribe } = wp.data;
const { DateTimePicker } = wp.components;
const { Panel, PanelBody, PanelRow } = wp.components;
import { useSelect } from '@wordpress/data';

const DateOrTemplate = lazy(() => import('./DateOrTemplate.js'));

function getRsvpmakerRestSettings() {
	const fromStore = wp?.data?.select?.('rsvpmaker')?.getSettings?.();
	// The store returns {} as default state, so only trust it if it has data
	if(fromStore?.post_type) return fromStore;
	// PHP localizes as rsvpmakerSettings (block bundle) or rsvpmaker_rest (sidebar script)
	return window?.rsvpmakerSettings?.post_type ? window.rsvpmakerSettings
		: window?.rsvpmaker_rest?.post_type ? window.rsvpmaker_rest
		: null;
}

var el = wp.element.createElement;
const { __ } = wp.i18n; // Import __() from wp.i18n
	
const RSVPMakerSidebarPlugin = function() {
const tab = 'basics';
const initialPostStatus = wp?.data?.select( 'core/editor' ).getEditedPostAttribute( 'status' );
const [openModal,setOpenModal] = useState(('draft' == initialPostStatus) || ('auto-draft' == initialPostStatus));

const end_times = Array();
const end_times_display = Array();
var datecount = '';
var first_date = '';
var additional_dates = '';
var time_display = '';
const rsvpdates = Array();

var post_id = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'id' );
const rsvpmaker_rest = getRsvpmakerRestSettings();
	return (
		<Suspense fallback={<p><em>Loading RSVPMaker tools ...</em></p>}>
			<DateOrTemplate rsvpmaker_rest={rsvpmaker_rest} onlySetup={true} />
			{el(
				wp.editor.PluginDocumentSettingPanel,
				{ title: __('RSVPMaker', 'rsvpmaker'), className: 'rsvpmaker-document-panel', initialOpen: true },
<div>
<DateOrTemplate rsvpmaker_rest={rsvpmaker_rest} skipSetup={true} />
{rsvpmaker_rest.bottom_message}
</div>
			)}
		</Suspense>
	);
}

let rsvpSidebarNoticesInitialized = false;
initRsvpSidebarNotices();

function initRsvpSidebarNotices() {
	if(rsvpSidebarNoticesInitialized) return;

	const tryInit = () => {
		if(rsvpSidebarNoticesInitialized) return true;
		const rsvpmaker_rest = getRsvpmakerRestSettings();
		if(!rsvpmaker_rest?.post_type) {
			return false;
		}
		/*
		// Only initialize for rsvpmaker and rsvpmaker_template post types—rsvpemail has its own
		if(rsvpmaker_rest.post_type != 'rsvpmaker_template' && rsvpmaker_rest.post_type != 'rsvpmaker') {
			rsvpSidebarNoticesInitialized = true;
			return true;
		}
		*/
		rsvpSidebarNoticesInitialized = true;
		runRsvpSidebarNotices(rsvpmaker_rest);
		return true;
	};

	if(tryInit()) return;

	// Wait for store/localized settings to be available, then run once.
	const unsubscribeInit = subscribe(() => {
		if(tryInit()) {
			unsubscribeInit();
		}
	});
}

function runRsvpSidebarNotices(rsvpmaker_rest) {
console.log('initRsvpSidebarNotices rsvpmaker_rest now',rsvpmaker_rest);

if(rsvpmaker_rest.post_type == 'rsvpmaker_template' || rsvpmaker_rest.post_type == 'rsvpmaker') {
wp.plugins.registerPlugin( 'rsvpmaker-sidebar-plugin', {
	render: RSVPMakerSidebarPlugin,
} );
// PluginDocumentSettingPanel ignores `initialOpen` once the user has a stored panel preference.
// The panel is controlled entirely by the core/edit-post store, so we force it open explicitly.
// We run twice: once synchronously (handles stored-closed preference) and once after React's
// first render via requestAnimationFrame (handles the case where the initial store state hasn't
// settled yet when the synchronous check runs).
const panelId = 'rsvpmaker-sidebar-plugin/rsvpmaker-document-panel';
const ensureRsvpPanelOpen = () => {
	if ( ! wp.data.select( 'core/edit-post' )?.isEditorPanelOpened?.( panelId ) ) {
		wp.data.dispatch( 'core/edit-post' ).toggleEditorPanelOpened( panelId );
	}
};
ensureRsvpPanelOpen();
requestAnimationFrame( ensureRsvpPanelOpen );
}

console.log('post type check',rsvpmaker_rest.post_type);
if(rsvpmaker_rest.post_type == 'rsvpemail') {
	wp.plugins.registerPlugin( 'rsvpmailer-sidebar-plugin', {
		render: RSVPEmailSidebarPlugin,
	} );
	console.log('registered email sidebar plugin');

	let wasSavingPost = wp.data.select( 'core/editor' ).isSavingPost();
	let wasAutosavingPost = wp.data.select( 'core/editor' ).isAutosavingPost();
	let wasPreviewingPost = wp.data.select( 'core/editor' ).isPreviewingPost();
	// determine whether to show notice
	subscribe( () => {
		const isSavingPost = wp.data.select( 'core/editor' ).isSavingPost();
		const isAutosavingPost = wp.data.select( 'core/editor' ).isAutosavingPost();
		const isPreviewingPost = wp.data.select( 'core/editor' ).isPreviewingPost();
		const shouldTriggerTemplateNotice = (
				( wasSavingPost && ! isSavingPost && ! wasAutosavingPost ) ||
				( wasAutosavingPost && wasPreviewingPost && ! isPreviewingPost )
		);

		// Save current state for next inspection.
		wasSavingPost = isSavingPost;
		wasAutosavingPost = isAutosavingPost;
		wasPreviewingPost = isPreviewingPost;

		if ( shouldTriggerTemplateNotice ) {
	wp.data.dispatch('core/notices').createNotice(
	'success', // Can be one of: success, info, warning, error.
	__('Preview & Send Email'), // Text string to display.
	{
		id: 'rsvpemialnotice', //assigning an ID prevents the notice from being added repeatedly
		isDismissible: true, // Whether the user can dismiss the notice.
		// Any actions the user can perform.
		actions: [
			{
				url: wp.data.select("core/editor").getPermalink(),
				label: __('View in email template'),
			}
		]
	}
);
wp.data.dispatch('core/notices').createNotice(
	'success', // Can be one of: success, info, warning, error.
	__('Preview & Send Email'), // Text string to display.
	{
		id: 'rsvpemialnowsnack', //assigning an ID prevents the notice from being added repeatedly
		isDismissible: true, // Whether the user can dismiss the notice.
		// Any actions the user can perform.
		type: 'snackbar',
		actions: [
			{
				url: wp.data.select("core/editor").getPermalink(),
				label: __('View in email template'),
			}
		]
	}
);
		}
} );

wp.data.dispatch('core/notices').createNotice(
	'info', // Can be one of: success, info, warning, error.
	__('Compose your message with the post title as the subject line and post content as the email body. Once you save and publish your post, preview it in the email template, choose your recipients, and send it.'), // Text string to display.
	{
		id: 'rsvpemialnotice', //assigning an ID prevents the notice from being added repeatedly
		isDismissible: true, // Whether the user can dismiss the notice.
	}
);			

}

var PluginPostPublishPanel = wp.editor.PluginPostPublishPanel;

function RSVPPluginPostPublishPanel() {
    return el(
        PluginPostPublishPanel,
        {
            className: 'rsvpmaker-post-publish-panel',
            title: __( 'RSVPMaker Post Published' ),
            initialOpen: true,
        },
    );
}

wp.plugins.registerPlugin( 'rsvpmaker-sidebar-postpublish', {
	render: RSVPPluginPostPublishPanel,
} );

if(rsvpmaker_rest.template_url != '') {
	wp.data.dispatch('core/notices').createNotice(
		'info', // Can be one of: success, info, warning, error.
			__('You are editing one event in a series defined by a template. To make changes you can apply to the whole series of events, switch to editing the template. You can also update the template based on your changes to this event.'), // Text string to display.
			{
				id: 'rsvptemplateedit', //assigning an ID prevents the notice from being added repeatedly
				isDismissible: true, // Whether the user can dismiss the notice.
				// Any actions the user can perform.
				actions: [
					{
						url: rsvpmaker_rest.template_url,
						label: rsvpmaker_rest.template_label,
					},
					...(rsvpmaker_rest.override_template_url && rsvpmaker_rest.override_template_url != '' ? [{
						url: rsvpmaker_rest.override_template_url,
						label: __('Copy to template and related events'),
					}] : []),
				]
			}
	);
}

if(rsvpmaker_rest.projected_url && rsvpmaker_rest.projected_url != '') {
	console.log('rsvpmaker_rest.projected_url:', rsvpmaker_rest.projected_url);
	wp.data.dispatch('core/notices').createNotice(
		'info', // Can be one of: success, info, warning, error.
		__('You are editing a template used to create or update rsvpmaker events.'), // Text string to display.
		{
			id: 'projectedprompt', //assigning an ID prevents the notice from being added repeatedly
			isDismissible: true, // Whether the user can dismiss the notice.
			// Any actions the user can perform.
			actions: [
				{
					url: rsvpmaker_rest.projected_url,
					label: rsvpmaker_rest.projected_label,
				},
			]
		}
	);	
}

const isEditorSidebarOpened = wp.data.select( 'core/edit-post' ).isEditorSidebarOpened();
if ( ! isEditorSidebarOpened ) {
	wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar('edit-post/document');
}
if(rsvpmaker_rest.post_type == 'rsvpmaker_template') {
	let wasSavingPost = wp.data.select( 'core/editor' ).isSavingPost();
	let wasAutosavingPost = wp.data.select( 'core/editor' ).isAutosavingPost();
	let wasPreviewingPost = wp.data.select( 'core/editor' ).isPreviewingPost();
	// determine whether to show notice
	subscribe( () => {
		const isSavingPost = wp.data.select( 'core/editor' ).isSavingPost();
		const isAutosavingPost = wp.data.select( 'core/editor' ).isAutosavingPost();
		const isPreviewingPost = wp.data.select( 'core/editor' ).isPreviewingPost();
		const shouldTriggerTemplateNotice = (
				( wasSavingPost && ! isSavingPost && ! wasAutosavingPost ) ||
				( wasAutosavingPost && wasPreviewingPost && ! isPreviewingPost )
		);

		// Save current state for next inspection.
		wasSavingPost = isSavingPost;
		wasAutosavingPost = isAutosavingPost;
		wasPreviewingPost = isPreviewingPost;

		if ( shouldTriggerTemplateNotice ) {
	const currentPostId = wp.data.select( 'core/editor' ).getCurrentPostId();
	const projectedUrl = (rsvpmaker_rest.projected_url && rsvpmaker_rest.projected_url != '')
		? rsvpmaker_rest.projected_url
		: ((rsvpmaker_rest.admin_url && currentPostId) ? `${rsvpmaker_rest.admin_url}edit.php?post_type=rsvpmaker&page=rsvpmaker_template_list&t=${currentPostId}` : '');
	if(!projectedUrl) {
		return;
	}

	wp.data.dispatch('core/notices').createNotice(
	'success', // Can be one of: success, info, warning, error.
	__('Create/Update events based on template'), // Text string to display.
	{
		id: 'rsvpcreateupdatenotice', //assigning an ID prevents the notice from being added repeatedly
		isDismissible: true, // Whether the user can dismiss the notice.
		// Any actions the user can perform.
		actions: [
			{
				url: projectedUrl,
				label: __('Go to Create/Update screen'),
			}
		]
	}
);
wp.data.dispatch('core/notices').removeNotice('projectedprompt');
wp.data.dispatch('core/notices').createNotice(
	'success', // Can be one of: success, info, warning, error.
	__('Create/Update events based on template'), // Text string to display.
	{
		id: 'rsvptemplatesnack', //assigning an ID prevents the notice from being added repeatedly
		isDismissible: true, // Whether the user can dismiss the notice.
		// Any actions the user can perform.
		type: 'snackbar',
		actions: [
			{
				url: projectedUrl,
				label: __('Go to Create/Update screen'),
			}
		]
	}
);
		}
} );
}
if(rsvpmaker_rest.post_type == 'rsvpmaker') {
	if(rsvpmaker_rest.override_template_url && rsvpmaker_rest.override_template_url != '') {
		let wasSavingPost = wp.data.select( 'core/editor' ).isSavingPost();
		let wasAutosavingPost = wp.data.select( 'core/editor' ).isAutosavingPost();
		let wasPreviewingPost = wp.data.select( 'core/editor' ).isPreviewingPost();
		// determine whether to show notice
		subscribe( () => {
			const isSavingPost = wp.data.select( 'core/editor' ).isSavingPost();
			const isAutosavingPost = wp.data.select( 'core/editor' ).isAutosavingPost();
			const isPreviewingPost = wp.data.select( 'core/editor' ).isPreviewingPost();
			const shouldTriggerTemplateOverrideNotice = (
					( wasSavingPost && ! isSavingPost && ! wasAutosavingPost ) ||
					( wasAutosavingPost && wasPreviewingPost && ! isPreviewingPost )
			);

			// Save current state for next inspection.
			wasSavingPost = isSavingPost;
			wasAutosavingPost = isAutosavingPost;
			wasPreviewingPost = isPreviewingPost;

			if ( shouldTriggerTemplateOverrideNotice ) {
		const permalink = wp.data.select( 'core/editor' ).getPermalink();
		wp.data.dispatch('core/notices').createNotice(
			'success', // Can be one of: success, info, warning, error.
			__('Event updated.'), // Text string to display.
			{
				id: 'rsvptemplateviewupdated', // assigning an ID prevents the notice from being added repeatedly
				isDismissible: true, // Whether the user can dismiss the notice.
				type: 'snackbar',
				actions: [
					{
						url: permalink,
						label: __('View updated event'),
					}
				]
			}
		);
		wp.data.dispatch('core/notices').createNotice(
			'success', // Can be one of: success, info, warning, error.
			__('Option: make your changes to this event the new standard.'), // Text string to display.
			{
				id: 'rsvptemplateovernide', // assigning an ID prevents the notice from being added repeatedly
				isDismissible: true, // Whether the user can dismiss the notice.
				type: 'snackbar',
				actions: [
					{
						url: rsvpmaker_rest.override_template_url,
						label: __('Copy to template'),
					}
				]
			}
		);
			}
	} );
	}
}

}

const RSVPEmailSidebarPlugin = function() {
	const rsvpmaker_rest = getRsvpmakerRestSettings();
	return	el(
			wp.editor.PluginPostStatusInfo,
			{},
<div><h3>{__('Email Editor','rsvpmaker')}</h3><p>{__('Use the WordPress editor to compose the body of your message, with the post title as your subject line. View post will display your content in an email template, with a user interface for addressing options.','rsvpmaker')}</p>
<p><a href="https://rsvpmaker.com/knowledge-base/using-rsvp-mailer/" target="_blank">Documentation</a></p>
<p><strong>Design Options</strong></p>
<p>Visit the <a href={rsvpmaker_rest.email_design_screen}>Email Design Templates screen</a> to edit the default template for newsletters, the transactional template for notifications and confirmation messages, and customize the email CSS.</p>
</div>
);
}
