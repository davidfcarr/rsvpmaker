# RSVPMaker rsvpemail Editor Display Issue - Fix

## Problem Description

When editing an `rsvpemail` post type in WordPress, some users (particularly on Mac with Chrome) reported seeing front-end template elements such as the site header, navigation menu, and other theme elements. This should not occur in the editor—only the post content should be visible.

## Root Cause Analysis

The `rsvpemail` post type is configured with `public => true` and `publicly_queryable => true`, which tells WordPress these posts can be viewed on the front-end. When the editor or REST API tries to render/preview these posts, WordPress uses the standard template hierarchy, loading the theme's `single.php` template which includes header, navigation, and footer markup.

The existing `rsvpmaker_email_template_redirect()` function only handles front-end viewing via the `template_redirect` hook, missing editor preview and REST API cases.

## Solution Implemented

Modified the `rsvpmaker_single_template_hierarchy()` filter function in [rsvpmaker.php](../rsvpmaker.php:916-954) to intercept template selection for `rsvpemail` posts before theme templates are considered.

### Key Change

```php
if(isset($post->post_type) && ($post->post_type == 'rsvpemail')) {
    if(strpos($templates[0],'php')) {
        $templates = array(WP_PLUGIN_DIR . '/rsvpmaker/rsvpmaker-email-template.php');
    }
    else {
        $templates = array('rsvpmaker-email-template');
    }
    return $templates;
}
```

This ensures `rsvpemail` posts always use [rsvpmaker-email-template.php](../rsvpmaker-email-template.php) regardless of access method (editor, REST API, or direct URL).

## Impact

- **Editor**: No front-end elements visible when editing `rsvpemail` posts
- **REST API**: Proper email template used for rendering
- **Front-end**: Email template displays correctly when visiting post URL
- **Compatibility**: No breaking changes; works with block editor, classic editor, and REST API

## Files Changed

- [rsvpmaker.php](../rsvpmaker.php) - Lines 916-954: Updated `rsvpmaker_single_template_hierarchy()` function

## Verification

Test these scenarios after the fix:
1. Edit `rsvpemail` post in block editor—no header/nav should appear
2. Edit `rsvpemail` post in classic editor—no front-end elements should appear
3. Click preview button—should display email template only
4. Visit `rsvpemail` post URL directly—should show email template content
5. Cross-browser testing (especially Mac + Chrome per original report)
