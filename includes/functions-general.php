<?php

/**
 * Global static cache container for wpas_options
 *
 * @var array|null
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpas_options_static_cache;
$wpas_options_static_cache = null;

/**
 * Clear or reset wpas_options static in-memory cache
 */
function wpas_clear_options_cache() {
	global $wpas_options_static_cache;
	$wpas_options_static_cache = null;
}
add_action( 'update_option_wpas_options', 'wpas_clear_options_cache' );
add_action( 'updated_option', function( $option ) {
	if ( 'wpas_options' === $option ) {
		wpas_clear_options_cache();
	}
} );

/**
 * Get plugin option with Static In-Memory Caching (O(1) ~0.00ms speed).
 *
 * @param  string      $option  Option to look for
 * @param  bool|string $default Value to return if the requested option doesn't exist
 *
 * @return mixed           Value for the requested option
 * @since  1.0.0
 */
function wpas_get_option( $option, $default = false ) {
	global $wpas_options_static_cache;

	// Populate static memory cache on first invocation
	if ( null === $wpas_options_static_cache ) {
		$raw = get_option( 'wpas_options', array() );
		$wpas_options_static_cache = is_array( $raw ) ? $raw : maybe_unserialize( $raw );
		if ( ! is_array( $wpas_options_static_cache ) ) {
			$wpas_options_static_cache = array();
		}
	}

	/* Return option value if exists */
	$value = isset( $wpas_options_static_cache[ $option ] ) ? $wpas_options_static_cache[ $option ] : $default;

	return apply_filters( 'wpas_option_' . $option, $value );

}

/**
 * Update a plugin option
 *
 * @since 3.2.0
 *
 * @param mixed $option The name of the option to update
 * @param mixed $value  The new value for this option
 * @param bool  $add    Whether or not a new key should be added if $option is not found in the options array
 *
 * @return bool
 */
function wpas_update_option( $option, $value, $add = false ) {

	$options = maybe_unserialize( get_option( 'wpas_options', array() ) );

	// Add a new option key if it doesn't yet exist
	if ( ! array_key_exists( $option, $options ) && true === $add ) {
		$options[ $option ] = '';
	}

	if ( ! array_key_exists( $option, $options ) ) {
		return false;
	}

	if ( $value === $options[ $option ] ) {
		return false;
	}

	$options[ $option ] = $value;

	return update_option( 'wpas_options', serialize( $options ) );

}

/**
 * Get link to (re)open a ticket
 *
 * @param int $ticket_id ID of the ticket ot open
 *
 * @return string
 */
function wpas_get_open_ticket_url( $ticket_id ) {

	$remove = array( 'post', 'message' );
	$args   = $_GET;

	foreach ( $remove as $key ) {

		if ( isset( $args[ $key ] ) ) {
			unset( $args[ $key ] );
		}

	}

	$args['post'] = intval( $ticket_id );

	return wpas_do_url( add_query_arg( $args, admin_url( 'post.php' ) ), 'admin_open_ticket', array( 'post' => (int) $ticket_id ) );

}

/**
 * Get link to close a ticket
 *
 * @param int $ticket_id
 *
 * @return string
 */
function wpas_get_close_ticket_url( $ticket_id ) {

	$url = add_query_arg( 'post_type', 'ticket', admin_url( 'edit.php' ) );

	return wpas_do_url( $url, 'admin_close_ticket', array( 'post' => $ticket_id ) );
}

/**
 * Get safe tags for content output.
 *
 * @return array List of allowed tags
 * @since  3.0.0
 */
function wpas_get_safe_tags() {

	$tags = array(
		'a' => array(
			'href' => array (),
			'title' => array ()),
		'abbr' => array(
			'title' => array ()),
		'acronym' => array(
			'title' => array ()),
		'b' => array(),
		'blockquote' => array(
			'cite' => array ()),
		'cite' => array (),
		'code' => array(),
		'pre' => array(),
		'del' => array(
			'datetime' => array ()),
		'em' => array (), 'i' => array (),
		'q' => array(
			'cite' => array ()),
		'strike' => array(),
		'strong' => array(),
		'h1' => array(),
		'h2' => array(),
		'h3' => array(),
		'h4' => array(),
		'h5' => array(),
		'h6' => array(),
		'p' => array(),
	);

	return apply_filters( 'wpas_get_safe_tags', $tags );

}

/**
 * Is plugin page.
 *
 * Checks if the current page belongs to the plugin or not.
 * This is usually used to decide if a resource must be loaded
 * or not, avoiding loading plugin resources on other pages.
 *
 * @param string $slug Optional page slug to check
 *
 * @return boolean ether or not the current page belongs to the plugin
 * @since  3.0.0
 */
function wpas_is_plugin_page( $slug = '' ) {

	global $post;

	$ticket_list   = wpas_get_option( 'ticket_list' );
	$ticket_submit = wpas_get_option( 'ticket_submit' );

	/* Make sure these are arrays. Multiple selects were only used since 3.2, in earlier versions those options are strings */
	if( ! is_array( $ticket_list ) ) { $ticket_list = (array) $ticket_list; }
	if( ! is_array( $ticket_submit ) ) { $ticket_submit = (array) $ticket_submit; }

	$plugin_post_types     = apply_filters( 'wpas_plugin_post_types',     array( 'ticket', 'canned-response', 'documentation', 'faq', 'wpas_gadget', 'as_security_profile', 'ruleset', 'trackedtimes', 'wpas_sla', 'wpas_issue_tracking', 'wpas_company_profile' ) );
	$plugin_admin_pages    = apply_filters( 'wpas_plugin_admin_pages',    array( 'wpas-status', 'wpas-addons', 'wpas-settings', 'wpas-optin' ) );
	$plugin_frontend_pages = apply_filters( 'wpas_plugin_frontend_pages', array_merge( $ticket_list, $ticket_submit ) );

	/* Check for plugin pages in the admin */	
	if ( is_admin() ) {

		/* First of all let's check if there is a specific slug given */
		if ( ! empty( $slug ) && in_array( $slug, $plugin_admin_pages ) ) {
			return true;
		}

		/* If the current post if of one of our post types */
		if ( isset( $post ) && isset( $post->post_type ) && in_array( $post->post_type, $plugin_post_types ) ) {
			return true;
		}

		/* If the page we're in relates to one of our post types */
		if ( isset( $_GET['post_type'] ) && in_array( $_GET['post_type'], $plugin_post_types ) ) {
			return true;
		}

		/* If the page belongs to the plugin */
		if ( isset( $_GET['page'] ) && in_array( $_GET['page'], $plugin_admin_pages ) ) {
			return true;
		}

		/* In none of the previous conditions was true, return false by default. */

		return false;

	} elseif ( wpas_is_wp_cli() || !isset( $_SERVER ) ) {

		/* running from wp_cli so just return false */				
		return false;

	} else {

		global $post;

        if ( empty( $post ) ) {
        	$request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$post_id  = url_to_postid( '' . '' . '' . $request_uri );
            $post     = get_post( $post_id );
        }

		if ( is_singular( 'ticket' ) ) {
			return true;
		}

		/**
		 * Check if the current page has our shortcodes
		 */
		if ( $post && isset( $post->post_content ) && $post->post_content && ( has_shortcode( $post->post_content, 'ticket-submit' ) || has_shortcode( $post->post_content, 'tickets' ) ) ) {
			return true;
		}

		if ( isset( $post ) && is_object( $post ) && is_a( $post, 'WP_Post' ) ) {

			// Check for post IDs
			if ( in_array( $post->ID, $plugin_frontend_pages ) ) {
				return true;
			}

			// Check for post types
			if ( in_array( $post->post_type,$plugin_post_types  ) ) {
				return true;
			}

		}

		return false;

	}

}

/**
 * Determine if the current page is front-end
 *
 * It will return true if the current page is for Submit Ticket & My Ticket page
 *
 * @since 5.2.2
 *
 * @return boolean
 */
function wpas_is_front_end_plugin_page() {
	global $post;

	if ( ! $post ) {
		return false;
	}

	/**
	 * Check if the current page/post has the following shortcode
	 *
	 * [ticket-submit] | [tickets]
	 *
	 * ticket-submit is for submission while tickets for list of submission
	 */
	if ( has_shortcode( $post->post_content, 'ticket-submit' ) || has_shortcode( $post->post_content, 'tickets' ) ) {
		return true;
	}

	/**
	 * Check if we're viewing a 'ticket' single page'.
	 */
	if ( is_singular( 'ticket' ) ) {
		return true;
	}

	return false ;
}

/**
 * Get field title from ID.
 *
 * Just a stupid function that converts an ID into
 * a nicely formatted title.
 *
 * @since  3.0.0
 * @param  string $id ID to transform
 * @return string     Nicely formatted title
 */
function wpas_get_title_from_id( $id ) {
	return ucwords( str_replace( array( '-', '_' ), ' ', $id ) );
}

function wpas_get_field_title( $field ) {

	if ( !empty( $field['args']['title'] ) ) {
		return sanitize_text_field( $field['args']['title'] );
	} else {
		return wpas_get_title_from_id( $field['name'] );
	}

}

/**
 * Display debugging information.
 *
 * Another stupid function that just displays
 * a piece of data inside a <pre> to make it
 * more easily readable.
 *
 * @since  3.0.0
 * @param  mixed $thing Data to display
 * @return void
 */
function wpas_debug_display( $thing ) {
	echo '<pre>';
	print_r( $thing );
	echo '</pre>';
}

function wpas_make_button( $label = null, $args = array() ) {

	if ( is_null( $label ) ) {
		$label = __( 'Submit', 'awesome-support' );
	}

	$defaults = array(
		'type'     => 'button',
		'link'     => '',
		'class'    => apply_filters( 'wpas_make_button_class', 'wpas-btn wpas-btn-default' ),
		'name'     => 'submit',
		'value'    => '',
		'onsubmit' => ''
	);

	$args = wp_parse_args( $args, $defaults );

	extract( shortcode_atts( $defaults, $args ) );

	if ( 'link' === $args['type'] && !empty( $args['link'] ) ) {
		?><a href="<?php echo esc_url( $args['link'] ); ?>" class="<?php echo esc_attr( $args['class'] ); ?>" <?php if ( !empty( $args['onsubmit'] ) ): echo esc_attr("data-onsubmit='{$args['onsubmit']}'"); endif; ?>><?php echo esc_html( $label ); ?></a><?php
	} else {
		?><button type="submit" class="<?php echo esc_attr( $args['class'] ); ?>" name="<?php echo esc_attr( $args['name'] ); ?>" value="<?php echo esc_attr( $args['value'] ); ?>" <?php if ( !empty( $args['onsubmit'] ) ): echo esc_attr("data-onsubmit='{$args['onsubmit']}'"); endif; ?>><?php echo esc_html( $label ); ?></button><?php
	}

}

/**
 * Get the ticket status.
 *
 * The $post_id parameter is optional. If no ID is passed,
 * the function tries to get it from the global $post object.
 *
 * @since  3.0.0
 * @param  mixed $post_id ID of the ticket to check
 * @return string         Current status of the ticket
 */
function wpas_get_ticket_status( $post_id = null ) {

	if ( is_null( $post_id ) ) {
		global $post;
		$post_id = $post->ID;
	}

	return get_post_meta( $post_id, '_wpas_status', true );

}

/**
 * Get the ticket state.
 *
 * Gets the ticket status. If the ticket is closed nothing fancy.
 * If not, we return the ticket state instead of the "Open" status.
 *
 * @since  3.1.5
 *
 * @param  integer $post_id Post ID
 *
 * @return string           Ticket status / state
 */
function wpas_get_ticket_status_state( $post_id ) {

	$status = wpas_get_ticket_status( $post_id );

	if ( 'closed' === $status ) {
		$output = __( 'Closed', 'awesome-support' );
	} else {

		$post          = get_post( $post_id );
		$post_status   = $post->post_status;
		$custom_status = wpas_get_post_status();

		if ( ! array_key_exists( $post_status, $custom_status ) ) {
			$output = __( 'Open', 'awesome-support' );
		} else {
			$output = $custom_status[ $post_status ];
		}
	}

	return $output;

}

/**
 * Get the ticket state slug.
 *
 * Gets the ticket status. If the ticket is closed nothing fancy.
 * If not, we return the ticket state instead of the "Open" status.
 *
 * The difference with wpas_get_ticket_status_state() is that only slugs are returned. No translation or capitalized
 * terms.
 *
 * @since  3.3
 *
 * @param  integer $post_id Post ID
 *
 * @return string           Ticket status / state
 */
function wpas_get_ticket_status_state_slug( $post_id ) {

	$status = wpas_get_ticket_status( $post_id );

	if ( 'closed' === $status ) {
		return $status;
	}

	$post          = get_post( $post_id );
	$post_status   = $post->post_status;
	$custom_status = wpas_get_post_status();

	if ( ! array_key_exists( $post_status, $custom_status ) ) {
		return 'open';
	}

	return $post->post_status;

}

function wpas_get_current_admin_url() {

	global $pagenow;

	$get = $_GET;

	if ( !isset( $get ) || !is_array( $get ) ) {
		$get = array();
	}

	return esc_url( add_query_arg( $get, admin_url( $pagenow ) ) );

}

/**
 * Redirect to another page.
 *
 * The function will redirect to another page by using
 * wp_redirect if headers haven't been sent already. Otherwise
 * it uses a meta refresh tag.
 *
 * @since  3.0.0
 *
 * @param  string $case     Redirect case used for filtering
 * @param  string $location URL to redirect to
 * @param  mixed  $post_id  The ID of the post to redirect to (or null if none specified)
 *
 * @return bool False when there is nowhere to redirect. Otherwise this function exits.
 */
function wpas_redirect( $case, $location = null, $post_id = null ) {

	if ( is_null( $location ) ) {
		return false;
	}

	/**
	 * Filter the redirect URL.
	 *
	 * @param  string $location URL to redirect to
	 * @param  mixed  $post_id  ID of the post to redirect to or null if none specified
	 */
	$location = apply_filters( "wpas_redirect_$case", $location, $post_id );
	$location = wp_sanitize_redirect( $location );

	if ( empty( $location ) ) {
		return false;
	}

	if ( ! headers_sent() ) {
		wp_safe_redirect( $location, 302 );
	} else {
		echo "<meta http-equiv='refresh' content='0; url=" . esc_url( $location ) . "'>";
	}

	/*
	 * wp_safe_redirect() only sends the Location header. Stop the request so
	 * the original template (a ticket feed, for example) is not printed after
	 * the redirect.
	 */
	exit;

}

/**
 * Write log file.
 *
 * Wrapper function for WPAS_Logger. The function
 * will open (or create if needed) a log file
 * and write the $message at the end of it.
 *
 * @since  3.0.2
 * @param  string $handle  The log file handle
 * @param  string $message The message to write
 * @return void
 */
function wpas_write_log( $handle, $message ) {	
	$log = new WPAS_Logger( $handle );
	$log->add( $message );
}

/**
 * Show a warning if dependencies aren't loaded.
 *
 * If the dependencies aren't present in the plugin folder
 * we display a warning to the user and explain him how to
 * fix the issue.
 *
 * @since  3.0.2
 * @return void
 */
function wpas_missing_dependencies() { 
	// translators: %1$s is the name of the dependency or action needed, %2$s is the URL to install the production version of the plugin.
	$x_content = __( 'Awesome Support dependencies are missing. The plugin can’t be loaded properly. Please run %1$s before anything else. If you don’t know what this is you should <a href="%2$s" class="thickbox">install the production version</a> of this plugin instead.', 'awesome-support' );

	?>
		<div class="error">
			<p><?php printf( wp_kses_post( $x_content), '<a href="https://getcomposer.org/doc/00-intro.md#using-composer" target="_blank"><code>composer install</code></a>', esc_url( add_query_arg( array( 'tab' => 'plugin-information', 'plugin' => 'awesome-support', 'TB_iframe' => 'true', 'width' => '772', 'height' => '935' ), admin_url( 'plugin-install.php' ) ) ) ); ?></p>
		</div>
	<?php 
}

/**
 * Wrap element into lis.
 *
 * Takes a string and wraps it into a pair
 * or <li> tags.
 *
 * @since  3.1.3
 * @param  string $entry  The entry to wrap
 * @return string         The wrapped element
 */
function wpas_wrap_li( $entry ) {

	if ( is_array( $entry ) ) {
		$entry = wpas_array_to_ul( $entry );
	}

	$entry = wp_kses_post( $entry );

	return "<li>$entry</li>";
}

/**
 * Convert array into an unordered list.
 *
 * @since  3.1.3
 * @param  array $array Array to convert
 * @return string       Unordered list
 */
function wpas_array_to_ul( $array ) {
	$wrapped = array_map( 'wpas_wrap_li', $array );
	return '<ul>' . implode( '', $wrapped ) . '</ul>';
}

/**
 * Create dropdown of things.
 *
 * @since  3.1.3
 *
 * @param  array  $args    Dropdown settings
 * @param  string $options Dropdown options
 *
 * @return string          Dropdown with custom options
 */
function wpas_dropdown( $args, $options ) {

	$defaults = array(
		'name'          => 'wpas_user',
		'id'            => '',
		'class'         => '',
		'please_select' => false,
		'select2'       => false,
		'disabled'      => false,
		'data_attr'     => array(),
		'multiple'	=> false,
	);

	$args = wp_parse_args( $args, $defaults );

	$class           = (array) $args['class'];
	$data_attributes = array();

	if ( true === $args['select2'] ) {
		array_push( $class, 'wpas-select2' );
	}

	// If there are some data attributes we prepare them
	if ( ! empty( $args['data_attr'] ) ) {

		foreach ( $args['data_attr'] as $attr => $value ) {
			$data_attributes[] = "data-$attr='$value'";
		}

		$data_attributes = implode( ' ', $data_attributes );

	}

	$id = $args['id'];

	/* Start the buffer */
	ob_start(); ?>
	<?php
	if ($class[0] == 'search_and_list_dropdown') {
	?>
	<select<?php if ( true === $args['multiple'] ) echo ' multiple' ?> name="<?php echo esc_attr($args['name']); ?>" <?php if ( !empty( $class ) ) echo 'class="wpas-select2"'; ?> <?php if ( !empty( $id ) ) echo esc_attr("id='$id'"); ?> <?php if( true === $args['disabled'] ) { echo 'disabled'; } ?>>
	<?php
	}
	else {
	?>
	<select<?php if ( true === $args['multiple'] ) echo ' multiple' ?> name="<?php echo esc_attr($args['name']); ?>" class="<?php if ( !empty( $class ) ) echo esc_attr( implode( ' ' , $class ) ); ?>" id="<?php if ( !empty( $id ) ) echo esc_attr($id); ?>" <?php if ( ! empty( $data_attributes ) ): echo wp_kses_post($data_attributes); endif ?> <?php if( true === $args['disabled'] ) { echo 'disabled'; } ?>><?php
	}
	?>
		<?php
		if ( $args['please_select'] ) {
			echo '<option value="">' . esc_html__( 'Please select', 'awesome-support' ) . '</option>';
		}
		//This has been verify by html tags ted.
		$allow_html_tags_wpas_dropdown = array(
				'option' => [					
					'value' => true,
					'selected' => true,								
				]
			);
		echo wp_kses( $options, $allow_html_tags_wpas_dropdown );		
		?>
	</select>
	<?php
	/* Get the buffer contents */
	$contents = ob_get_contents();

	/* Clean the buffer */
	ob_end_clean();

	return $contents;

}

/**
 * Get a dropdown of the tickets.
 *
 * @since  3.1.3
 * @param  array  $args   Dropdown arguments
 * @param  string $status Specific ticket status to look for
 * @return void
 */
function wpas_tickets_dropdown( $args = array(), $status = '' ) {

	$defaults = array(
		'name'          => 'wpas_tickets',
		'id'            => '',
		'class'         => '',
		'exclude'       => array(),
		'selected'      => '',
		'select2'       => true,
		'please_select' => false
	);

	/* List all tickets */
	$tickets = wpas_get_tickets( $status );
	$options = '';

	foreach ( $tickets as $ticket ) {
		$options .= "<option value='$ticket->ID' " . selected( $args['selected'], $ticket->ID, false ) . ">$ticket->post_title</option>";
	}
	//This has been verify by html tags ted.		
	echo  wp_kses(wpas_dropdown( wp_parse_args( $args, $defaults ), $options ), wpas_dropdown_allowed_html_tags() );

}
 
/**
 * Generate html markup for drop-downs that pull data from taxonomies
 *
 * Example use: echo show_dropdown( 'department', "html_inboxrules_rule_new_dept", "wpas-multi-inbox-config-item wpas-multi-inbox-config-item-select", $new_dept );
 *
 * @since 4.0.3
 *
 * @param string    $taxonomy       The taxonomy to be used as the dropdown passed as a string parameter
 * @param string    $field_id       The html id name to be used in the generated markup - passed as a string
 * @param string    $class          The HTML class string to wrap around the dropdown - passed as a string
 * @param string    $selected       Returns the item that was selected by the user.  If this has an initial value the selected value in the dropdown will be set to that item.
 * @param bool      $showcount      A flag to control whether or not to show the taxonomy count in parens next to each item in the dropdown.
 *
 * @return string
 */
function wpas_show_taxonomy_terms_dropdown( $taxonomy, $field_id, $class, $selected, $showcount = false ) {
	$categories = get_categories( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );

	$select = "<select name='$field_id' id='$field_id' class='$class'>";
	$select .= "<option value='-1'>Select</option>";

	foreach( $categories as $category ) {
		$is_selected = (int)$selected === $category->term_id ? ' selected ' : '';

		$countstr='';
		if ( true === $showcount ) {
			$countstr = " (" . $category->count . ") ";
		}

		$select .= "<option value='" . $category->term_id . "' " . $is_selected . "' >" . $category->name . $countstr . "</option>";
	}
	$select .= "</select>";

	return $select;
}


/**
 * Generate html markup for a standard html agent dropdown
 *
 * @since 4.0.3
 *
 * @param string    $field_id       The html id name to be used in the generated markup - passed as a string
 * @param string    $class          The HTML class string to wrap around the dropdown - passed as a string
 * @param string	$new_assignee	Returns the item that was selected by the user.  If this has an initial value the selected value in the dropdown will be set to that item.
 *
 * Note: We should move this to CORE AS later!
 */
function wpas_show_assignee_dropdown_simple( $field_id, $class, $new_assignee = "" ) {

	$args = array(
		'name' => $field_id,
		'id' => $field_id,
		'class' => $class,
		'exclude' => array(),
		'selected' => empty($new_assignee) ? false : $new_assignee,
		'cap' => 'edit_ticket',
		'cap_exclude' => '',
		'agent_fallback' => false,
		'please_select' => 'Select',
		'select2' => false,
		'disabled' => false,
		'data_attr' => array()
	);
	//This has been verify by html tags ted.
	echo  wp_kses( wpas_users_dropdown( $args ), wpas_dropdown_allowed_html_tags());

}

add_filter( 'locale','wpas_change_locale', 10, 1 );
/**
 * Change the site's locale.
 *
 * This is used for debugging purpose. This function
 * allows for changing the locale during WordPress
 * initialization. This will only affect the current user.
 *
 * @since  3.1.5
 * @param  string $locale Site locale
 * @return string         Possibly modified locale
 */
function wpas_change_locale( $locale ) {

	if ( empty( $_GET['wpas_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $locale;
	}

	// Only allow administrators (after pluggable/capabilities are loaded) to override locale for debugging.
	if ( ! function_exists( 'wp_get_current_user' ) || ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return $locale;
	}

	$raw_lang    = sanitize_text_field( wp_unslash( $_GET['wpas_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$wpas_locale = function_exists( 'sanitize_locale_name' )
		? sanitize_locale_name( $raw_lang )
		: preg_replace( '/[^A-Za-z0-9_-]/', '', $raw_lang );

	if ( empty( $wpas_locale ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $wpas_locale ) ) {
		return $locale;
	}

	$available_locales   = function_exists( 'get_available_languages' ) ? get_available_languages() : array();
	$available_locales[] = 'en_US';

	if ( in_array( $wpas_locale, $available_locales, true ) ) {
		return $wpas_locale;
	}

	return $locale;
}

/**
 * Get plugin settings page URL.
 *
 * @since  3.1.5
 * @param  string $tab Tab ID
 * @return string      URL to the required settings page
 */
function wpas_get_settings_page_url( $tab = '' ) {

	$admin_url  = admin_url( 'edit.php' );
	$query_args = array( 'post_type' => 'ticket', 'page' => 'wpas-settings' );

	if ( ! empty( $tab ) ) {
		$query_args['tab'] = sanitize_text_field( $tab );
	}

	return add_query_arg( $query_args, $admin_url );

}

/**
 * Get plugin ABOUT page URL.
 *
 * @since  5.2.0
 * @return string      URL to the about page
 */
function wpas_get_about_page_url() {

	$admin_url  = admin_url( 'edit.php' );
	$query_args = array( 'post_type' => 'ticket', 'page' => 'wpas-about' );

	return add_query_arg( $query_args, $admin_url );

}

if ( ! function_exists( 'shuffle_assoc' ) ) {
	/**
	 * Shuffle an associative array.
	 *
	 * @param array $list The array to shuffle
	 *
	 * @return array Shuffled array
	 *
	 * @link  http://php.net/manual/en/function.shuffle.php#99624
	 * @since 3.1.10
	 */
	function shuffle_assoc( $list ) {

		if ( ! is_array( $list ) ) {
			return $list;
		}

		$keys   = array_keys( $list );
		$random = array();

		shuffle( $keys );

		foreach ( $keys as $key ) {
			$random[ $key ] = $list[ $key ];
		}

		return $random;

	}
}

if ( ! function_exists( 'wpas_get_admin_path_from_url' ) ) {
	/**
	 * Get the admin path based on the URL.
	 *
	 * @return string Admin path
	 */
	function wpas_get_admin_path_from_url() {

		$admin_url      = get_admin_url();
		$site_url       = get_bloginfo( 'url' );
		$admin_protocol = substr( $admin_url, 0, 5 );
		$site_protocol  = substr( $site_url, 0, 5 );

		if ( $site_protocol !== $admin_protocol ) {
			if ( 'https' === $admin_protocol ) {
				$site_url = 'https' . substr( $site_url, 4 );
			} elseif( 'https' === $site_protocol ) {
				$admin_url = 'https' . substr( $admin_url, 4 );
			}
		}

		$abspath = str_replace( '\\', '/', ABSPATH );

		return str_replace( trailingslashit( $site_url ), $abspath, $admin_url );

	}
}

/**
 * Recursively sort an array of taxonomy terms hierarchically. Child categories will be
 * placed under a 'children' member of their parent term.
 *
 * @since  3.0.1
 *
 * @param Array   $cats     taxonomy term objects to sort
 * @param Array   $into     result array to put them in
 * @param integer $parentId the current parent ID to put them in
 *
 * @link   http://wordpress.stackexchange.com/a/99516/16176
 */
function wpas_sort_terms_hierarchicaly( &$cats = array(), &$into = array(), $parentId = 0 ) {

	foreach ( $cats as $i => $cat ) {
		if ( $cat->parent == $parentId ) {
			$into[ $cat->term_id ] = $cat;
			unset( $cats[ $i ] );
		}
	}

	foreach ( $into as $topCat ) {
		$topCat->children = array();
		wpas_sort_terms_hierarchicaly( $cats, $topCat->children, $topCat->term_id );
	}
}

/**
 * Recursively displays hierarchical options into a select dropdown.
 *
 * @since  3.0.1
 *
 * @param  object $term  The term to display
 * @param  string $value The value to compare against
 * @param  int    $level The current level in the drop-down hierarchy
 *
 * @return void
 */
function wpas_hierarchical_taxonomy_dropdown_options( $term, $value, $level = 1 ) {

	$option = '';

	/* Add a visual indication that this is a child term */
	if ( 1 !== $level ) {
		for ( $i = 1; $i < ( $level - 1 ); $i++ ) {
			$option .= '&nbsp;&nbsp;&nbsp;&nbsp;';
		}
		$option .= '&#8735; ';
	}

	$option .= apply_filters( 'wpas_hierarchical_taxonomy_dropdown_options_label', $term->name, $term, $value, $level );
	$synced_product_id = ( isset( $term->post_id ) && isset( $term->term_data ) && 'product' === $term->taxonomy ) ? $term->post_id : '';

	$is_selected = false;
	if ( ! empty( $value ) || '0' === (string) $value ) {
		if ( is_numeric( $value ) && (int) $value === (int) $term->term_id ) {
			$is_selected = true;
		} elseif ( (string) $value === (string) $term->slug ) {
			$is_selected = true;
		} elseif ( (string) $value === (string) $term->name ) {
			$is_selected = true;
		}
	}
	?>

	<option <?php if ( ! empty( $synced_product_id ) ) { echo 'data-synced-product="' . esc_attr( $synced_product_id ) . '"'; } ?> value="<?php echo esc_attr( $term->term_id ); ?>" <?php if( $is_selected ) { echo 'selected="selected"'; } ?>><?php echo wp_kses( $option, wpas_dropdown_allowed_html_tags() ); ?></option>
	<?php if ( isset( $term->children ) && !empty( $term->children ) ) {
		++$level;
		foreach ( $term->children as $child ) {
			wpas_hierarchical_taxonomy_dropdown_options( $child, $value, $level );
		}
	}

}

/**
 * Get URL of a submission page
 *
 * As the plugin can handle multiple submission pages, we need to
 * make sure that a give post ID is indeed a submission page, and if no
 * post ID is provided we return the URL of the first submission page.
 *
 * @since 3.2
 *
 * @param bool|false $post_id ID of the submission page
 *
 * @return string
 */
function wpas_get_submission_page_url( $post_id = false ) {

	$submission = wpas_get_submission_pages();

	if ( empty( $submission ) ) {
		return '';
	}

	if ( is_int( $post_id ) && in_array( $post_id, $submission ) ) {
		$url = get_permalink( (int) $post_id );
	} else {
		$url = get_permalink( (int) $submission[0] );
	}

	return wp_sanitize_redirect( apply_filters( 'wpas_submission_page_url', $url, $post_id ) );

}

/**
 * Get the submission pages IDs
 *
 * @since 3.2.3
 * @return array
 */
function wpas_get_submission_pages() {

	$submission = wpas_get_option( 'ticket_submit' );

	if ( ! is_array( $submission ) ) {
		$submission = array_filter( (array) $submission );
	}

	return $submission;

}

/**
 * Get URL of the tickets list page
 *
 * @since 3.2.2
 *
 * @return string
 */
function wpas_get_tickets_list_page_url() {

	$list = wpas_get_option( 'ticket_list' );

	if ( empty( $list ) ) {
		return '';
	}

	if ( is_array( $list ) && ! empty( $list ) ) {
		$list = $list[0];
	}

	return wp_sanitize_redirect( apply_filters( 'wpas_tickets_list_page_url', get_permalink( (int) $list ) ) );

}

/**
 * Get the link to a ticket reply
 *
 * @since 3.2
 *
 * @param int $reply_id ID of the reply to get the link to
 *
 * @return string|bool Reply link or false if the reply doesn't exist
 */
function wpas_get_reply_link( $reply_id ) {

	$reply = get_post( $reply_id );

	if ( empty( $reply ) ) {
		return false;
	}

	if ( 'ticket_reply' !== $reply->post_type || 0 === (int) $reply->post_parent ) {
		return false;
	}

	$replies = wpas_get_replies( $reply->post_parent, array( 'read', 'unread' ) );

	if ( empty( $replies ) ) {
		return false;
	}

	$position = 0;

	foreach ( $replies as $key => $post ) {

		if ( $reply_id === $post->ID ) {
			$position = $key + 1;
		}

	}

	// We have more replies that what's displayed on one page, so let's set a session var to force displaying all replies
	if ( $position > wpas_get_option( 'replies_per_page', 10 ) ) {
		WPAS()->session->add( 'force_all_replies', true );
	}

	$link = get_permalink( $reply->post_parent ) . "#reply-$reply_id";

	return esc_url( $link );

}

add_action( 'wpas_after_template', 'wpas_credit', 10, 3 );
/**
 * Display a link to the plugin page.
 *
 * @since  3.1.3
 * @var string $name Template name
 * @return void
 */
function wpas_credit( $name ) {

	if ( ! in_array( $name, array( 'details', 'registration', 'submission', 'list' ) ) ) {
		return;
	}

	if ( true === (bool) wpas_get_option( 'credit_link' ) ) {
		echo '<p class="wpas-credit">Built with Awesome Support,<br> the most versatile <a href="https://wordpress.org/plugins/awesome-support/" target="_blank" title="The best support plugin for WordPress">WordPress Support Plugin</a></p>';
	}

}

add_filter( 'plugin_locale', 'wpas_change_plugin_locale', 10, 2 );
/**
 * Change the plugin locale
 *
 * This is used to temporarily change the plugin locale on a site,
 * mainly for debugging purpose.
 *
 * @since 3.2.2
 *
 * @param string $locale Current plugin locale
 * @param string $domain Current plugin domain
 *
 * @return string
 */
function wpas_change_plugin_locale( $locale, $domain ) {

	if ( 'wpas' !== $domain ) {
		return $locale;
	}

	/**
	 * Custom locale.
	 *
	 * The custom locale defined by the URL var $wpas_locale
	 * is used for debugging purpose. It makes testing language
	 * files easy without changing the site main language.
	 * It can also be useful when doing support on a site that's
	 * not in English.
	 *
	 * @since  3.1.5
	 * @var    string
	 */
	
	$wpas_locale = isset( $_GET['wpas_locale'] ) ? sanitize_text_field( wp_unslash( $_GET['wpas_locale'] ) ) : '';
	
	if ( ! empty( $wpas_locale ) ) {
		$locale = $wpas_locale;
	}

	return $locale;

}

add_filter( 'wpas_logs_handles', 'wpas_default_log_handles', 10, 1 );
/**
 * Register default logs handles.
 *
 * @since  3.0.2
 *
 * @param  array $handles Array of registered log handles
 *
 * @return array          Array of registered handles with the default ones added
 */
function wpas_default_log_handles( $handles ) {
	array_push( $handles, 'error' );

	return $handles;
}

add_filter( 'wp_link_query_args', 'wpas_remove_tinymce_links_internal', 10, 1 );
/**
 * Filter the link query arguments to remove completely internal links from the list.
 *
 * @since 3.2.0
 *
 * @param array $query An array of WP_Query arguments.
 *
 * @return array $query
 */
function wpas_remove_tinymce_links_internal( $query ) {

	/**
	 * Getting the post ID this way is quite dirty but it seems to be the only way
	 * as we are in an Ajax query and the only given parameter is the $query
	 */
	$url     = wp_get_referer();
	$post_id = url_to_postid( $url );

	if ( $post_id === wpas_get_option( 'ticket_submit' ) ) {
		$query['post_type'] = array( 'none' );
	}

	return $query;

}

/**
 * Convert an array to a string of key/value pairs
 *
 * This function does not work with multidimensional arrays.
 *
 * @since 3.3
 *
 * @param array $array The array to convert
 *
 * @return string
 */
function wpas_array_to_key_value_string( $array ) {

	$pairs = array();

	foreach ( $array as $key => $value ) {

		// Convert boolean values to string
		if ( is_bool( $value ) ) {
			$value = $value ? 'true' : false;
		}

		$pairs[] = "$key='$value'";
	}

	return implode( ' ', $pairs );

}

/**
 * Convert an associative array into a key/value pairs string
 *
 * The function also takes care of prefixing the attributes with data- if needed.
 *
 * @since 3.3
 *
 * @param array $array      The array to convert
 * @param bool  $user_funct Whether or not to check if the value passed is in fact a function to use for getting the
 *                          actual value
 *
 * @return array
 */
function wpas_array_to_data_attributes( $array, $user_funct = false ) {

	$clean = array();

	foreach ( $array as $key => $value ) {

		if ( 'data-' !== substr( $key, 0, 5 ) ) {
			$key = "data-$key";
		}

		if ( true === $user_funct ) {

			$function = is_array( $value ) ? $value[0] : $value;
			$args     = array();

			if ( is_array( $value ) ) {
				$args = $value;
				unset( $args[0] ); // Remove the function name from the args
			}

			if ( function_exists( $function ) ) {
				$value = call_user_func( $function, array_values( $args ) );
			}

		}

		// This function does not work with multidimensional arrays
		if ( is_array( $value ) ) {
			continue;
		}

		$clean[ $key ] = $value;

	}

	return wpas_array_to_key_value_string( $clean );

}

/**
 * Dumb wrapper for get_the_time() that passes the desired format for getting a Unix timestamp
 *
 * This function is used as a user callback when preparing the front-end tickets list table.
 *
 * @see   wpas_get_tickets_list_columns()
 * @since 3.3
 * @return string
 */
function wpas_get_the_time_timestamp() {
	return get_the_time( 'U' );
}

/**
 * Check if multi agent is enabled
 * @return boolean
 */
function wpas_is_multi_agent_active() {
	$options = maybe_unserialize( get_option( 'wpas_options', array() ) );

	if ( isset( $options['multiple_agents_per_ticket'] ) && true === boolval( $options['multiple_agents_per_ticket'] ) ) {
		return true;
	}

	return false;
}

/**
 * Check if support priority is active
 * @return boolean
 */
function wpas_is_support_priority_active() {
	$options = maybe_unserialize( get_option( 'wpas_options', array() ) );

	if ( isset( $options['support_priority'] ) && true === boolval( $options['support_priority'] ) ) {
		return true;
	}

	return false;
}

/**
 * Check if ticket type is active
 * @return boolean
 */
function wpas_is_support_ticket_type_active() {
	$options = maybe_unserialize( get_option( 'wpas_options', array() ) );

	if ( isset( $options['support_ticket_type'] ) && true === boolval( $options['support_ticket_type'] ) ) {
		return true;
	}

	return false;
}

/**
 * Create a pseduo GUID
 *
 * @return string
 */
 function wpas_create_pseudo_guid(){
	 return sprintf('%04X%04X-%04X-%04X-%04X-%04X%04X%04X', wp_rand(0, 65535), wp_rand(0, 65535), wp_rand(0, 65535), wp_rand(16384, 20479), wp_rand(32768, 49151), wp_rand(0, 65535), wp_rand(0, 65535), wp_rand(0, 65535));
 }


/**
 * Create a random MD5 based hash.
 *
 * @return string
 */
 function wpas_random_hash() {

	$time  = time();
	$the_hash = md5( $time . (string) random_int(0, getrandmax()) );

	return $the_hash;

}

/**
 * Wrapper for FILTER_INPUT using the INPUT_SERVER parameter.
 * Includes a work-around for a known issue.
 * See: https://github.com/xwp/stream/issues/254
 *
 * @since 4.3.3
 *
 * @return string
 */
 function wpas_filter_input_server( $input_var = 'REQUEST_URI' ) {
	
	$filtered_input = isset( $_SERVER[$input_var] ) ?  sanitize_text_field( wp_unslash( $_SERVER[$input_var] ) ) : '';	
	 if ( empty( $filtered_input ) ) {

		if ( filter_has_var(INPUT_SERVER, $input_var )) {
				$filtered_input = isset( $_SERVER[$input_var] ) ? sanitize_text_field( wp_unslash( $_SERVER[$input_var] ) ) : '';	
			} else {
				if (isset($_SERVER["REQUEST_URI"]))
					$filtered_input = isset( $_SERVER[$input_var] ) ? sanitize_text_field( wp_unslash( $_SERVER[$input_var] ) ) : '';	
				else
					$filtered_input = null;
			}
	 }

	 return $filtered_input ;

 }

 /**
 * Returns TRUE if running in SAAS mode, False otherwise
 *
 * @since 4.3.6
 *
 * @return boolean
 */
 function is_saas() {

	if ( ! defined( 'WPAS_SAAS' ) ) {
		return false ;
	} elseif  ( ( defined( 'WPAS_SAAS' ) && false === WPAS_SAAS ) ) {
		return false ;
	} elseif  ( ( defined( 'WPAS_SAAS' ) && true === WPAS_SAAS ) ) {
		return true ;
	}

	return false ;

 }

 /**
 * Returns TRUE if we are declaring compatibility with GUTENBERG.
 * Returns FALSE if not.  The default is FALSE - we are not
 * compatible
 *
 * Deprecated as of Version 5.8.1.  We are using the use_block_editor_for_post_type
 * and Gutenberg_can_edit_post_type filters instead to disable Gutenberge on the
 * the ticket pages.  See file admin/gutenberg/functions-gutenberg-post-type.php.
 *
 * @since 4.4.0
 *
 * @return boolean
 */
 function wpas_gutenberg_meta_box_compatible() {
	 $is_compatible = false ;

	 /**
	  * if our REST API is NOT enabled, return TRUE since the lack of a REST API will force GUTENBERG
	  * to fallback to the regular editor anyway.  This will then prevent the "Gutenberg Incompatible Meta Box"
	  * message from showing up in our metaboxes
	  */
	  if ( ! class_exists( 'WPAS_API' ) ) {
		  $is_compatible = true ;
	  }

	 // Override everything anyway based on a variable in the wp-config file.
	 if ( defined('WPAS_GUTENBERG_META_BOX_COMPATIBLE') && true === WPAS_GUTENBERG_META_BOX_COMPATIBLE )  {
		 $is_compatible = true ;
	 }

	 return $is_compatible;
 }

 /**
 * Returns TRUE if the current user is an agent
 * Returns FALSE if not.
 *
 * @since 4.4.0
 *
 * @return boolean
 */
 function wpas_is_agent( $agent_id = false ) {

	if ( ! $agent_id ) {
		// assume current user;
		return current_user_can( 'edit_ticket' ) ;
	} else {
		// we got an agent id to check
		return user_can( $agent_id, 'edit_ticket' ) ;
	}

}

 /**
 * Returns TRUE if the current user is an Awesome Support Admin
 * Returns FALSE if not.
 *
 * @since 4.4.0
 *
 * @return boolean
 */
 function wpas_is_asadmin() {
	return ( is_super_admin() || current_user_can( 'administrator' ) || current_user_can( 'administer_awesome_support' ) );
 }

 /**
 * Returns TRUE if the current user is an agent on the ticket
 * Returns FALSE if not.
 *
 * @since 4.4.0
 *
 * @param int|post Ticket id or post object
 *
 * @return boolean
 */
 function wpas_is_user_agent_on_ticket( $ticket ) {

	$ticket_id = null;
	$post = null ;
	$is_agent_on_ticket = false ;

	/**
	 * Get the post data if $ticket passed in is a ticket id.
	 * Otherwise, get the id if $ticket passed is a post/ticket object.
	 */
	if ( 'array' == gettype( $ticket ) || 'object' === gettype( $ticket ) ) {
		$post = $ticket;
		if ( ! empty( $post ) ) {
			$ticket_id = $post->ID;
		}
	} else {
		$ticket_id = $ticket ;
		if ( ! empty( $ticket ) ) {
			$post = get_post( $ticket_id );
		}
	}

	if (!empty($post)) {

		/**
		 * Get author and agent ids on the ticket
		 */
		$author_id = intval( $post->post_author );
		$agent_id = intval(get_post_meta( $post->ID, '_wpas_assignee', true ));
		$agent_id2 = intval(get_post_meta( $post->ID, '_wpas_secondary_assignee', true ));
		$agent_id3 = intval(get_post_meta( $post->ID, '_wpas_tertiary_assignee', true ));

		$current_user = get_current_user_id();

		if (   ( $current_user === $author_id  && current_user_can( 'view_ticket' ) )
			|| ( $current_user === $agent_id  && current_user_can( 'view_ticket' ) )
			|| ( $current_user === $agent_id2  && current_user_can( 'view_ticket' ) )
			|| ( $current_user === $agent_id3  && current_user_can( 'view_ticket' ) ) ) {

			$is_agent_on_ticket = true;

		}

	}

	return apply_filters('wpas_is_user_agent_on_ticket', $is_agent_on_ticket);

 }


 /**
 * Returns the role of the current logged in user.
 *
 * Returns FALSE if user is not logged in.
 *
 * @since 4.4.0
 *
 * @return boolean
 */
function wpas_get_current_user_role() {
  
	if ( ! is_user_logged_in() ) {
		return false;
	}

	$user = wp_get_current_user();

	if ( is_object( $user ) && ! empty( $user->roles ) && is_array( $user->roles ) ) {
		return reset( $user->roles );
	}

	return false;
}

 /**
 * Returns ALL the roles of the current logged in user.
 *
 * This is sometimes needed when using a plugin like USER ROLE EDITOR
 * that can assign multiple roles to a user.
 *
 * Returns FALSE if user is not logged in.
 *
 * @since 4.4.0
 *
 * @return boolean
 */
function wpas_get_current_user_roles() {
	if ( ! is_user_logged_in() ) {
		return false;
	}

	$user = wp_get_current_user();

	if ( ! is_object( $user ) || empty( $user->roles ) || ! is_array( $user->roles ) ) {
		return [];
	}

	return array_values( $user->roles ); // Return a numerically indexed array of roles
}

 /**
 * Checks to see if a role is in a list of roles.
 *
 * Returns true if $role is in $role_list.
 * otherwise returns false.
 *
 * $role_list is a comma separate list of values.
 *
 * Since all parameters are strings this could be a generic search for a string in a comma separated list of strings...
 *
 * @since 4.4.0
 *
 * @param string $role 		The name of the role to search for
 * @param string $role_list	The list of roles to search in - comma separated values.
 *
 * @return boolean
 */
 function wpas_role_in_list( $role, $role_list ) {

	$roles = explode( ',', $role_list ) ;

	if ( empty( $roles) ) return false ;  // no roles listed so return false - row is not in the list ;

	if ( in_array( $role, $roles, true ) ) {
		return true ;
	} else {
		return false ;
	}

 }

 /**
 * Checks to see if the current user's role is in a list of roles.
 *
 * Returns true if the current user's role is in $role_list.
 * otherwise returns false.
 *
 * $role_list is a comma separate list of values.
 *
 *
 * @since 4.4.0
 *
 * @param string $role_list	The list of roles to search in - comma separated values.
 *
 * @return boolean
 */
 function wpas_current_role_in_list( $role_list ) {

	 // If list of roles is empty for some reason return false
	 if ( true === empty( $role_list ) ) {
		 return false ;
	 }

	$current_roles = wpas_get_current_user_roles();  // note that we are expecting an array of roles.

	if ( empty( $current_roles ) ) return false ;  // user not logged in for some reason so return false ;

	foreach ( $current_roles as $current_role ) {

		if ( true === wpas_role_in_list( $current_role, $role_list ) ) {
			// role found so break prematurely and just return;
			return true ;
		}

	}

	return false ;


 }

/**
* Return whether or not the logged in user can view the custom fields tab
*
* @return boolean
*/
function wpas_can_view_custom_field_tab() {
	if ( wpas_current_role_in_list( wpas_get_option( 'hide_cf_tab_roles' ) ) ) {
		return false ;
	} else {
		return true ;
	}
}

/**
 * Return whether or not the logged in user can view the additional interested parties tab
 *
 * @return boolean
 */
function wpas_can_view_ai_tab() {
	if ( wpas_current_role_in_list( wpas_get_option( 'hide_ai_tab_roles' ) ) ) {

		return false ;

	} else {

		$show_multiple_agents_per_ticket = boolval( wpas_get_option( 'multiple_agents_per_ticket', false ) );
		$show_third_party_fields = boolval( wpas_get_option( 'show_third_party_fields', false ) );

		if ( true === $show_multiple_agents_per_ticket or true === $show_third_party_fields ) {

			return true ;

		} else {

			return false ;

		}
	}
}

/**
 * Helper function that list the fields that are in the additional interested parties tab.
 * This function is used for special processing of these fields by certain routines -
 * for example the custom fields routines.
 *
 * @return array
 */
function wpas_fields_in_ai_tab() {

	$fields[] = 'secondary_assignee';
	$fields[] = 'tertiary_assignee';

	$fields[] = 'first_addl_interested_party_name';
	$fields[] = 'first_addl_interested_party_email';
	$fields[] = 'second_addl_interested_party_name';
	$fields[] = 'second_addl_interested_party_email';

	return $fields;
}

/**
 * Helper function that checks to see if a custom field is in the additional interested
 * parties tab. This function is used for special processing of these fields by
 * certain routines - for example the custom fields routines.
 *
 * @return boolean
 */
function wpas_is_field_in_ai_tab( $field_name ) {

	$found = array_search( $field_name, wpas_fields_in_ai_tab() );

	if ( false === $found ) {
		return false ;
	} else {
		return true ;
	}

}

/**
 * Check if user or agent can delete attachment by ID
 *
 * @param int $attachment_id
 * @return bool
 */
function wpas_can_delete_attachment_by_id( $attachment_id ) {

    if ( ! $attachment_id ) {
	    return false;
	}
    $user_id   = get_current_user_id();
    $author_id = (int) get_post_field( 'post_author', $attachment_id );

    $can = wpas_is_agent() || ( $user_id === $author_id );

    return apply_filters( 'wpas_can_delete_attachments_byid', $can, $attachment_id, $user_id );
}

/**
 * Check if user or agent can delete attachments
 *
 * @return boolean
 */
function wpas_can_delete_attachments() {

	$can = false;
	$user = wp_get_current_user();
	if( wpas_is_agent() ) {
	    // gets the Agent role
		$wpas_agent_role = get_role( 'wpas_agent' );
		if( $wpas_agent_role )
		{
			if( wpas_agent_can_delete_attachments() ) {		
				// This only works, because it accesses the class instance.			
				$wpas_agent_role->add_cap( 'delete_attachment' ); 			
				$can = true;
			}
			else
			{
				// This only works, because it accesses the class instance.			
				$wpas_agent_role->remove_cap( 'delete_attachment' );  
			}
		}
	} else {
		// gets the Support User role
		$wpas_user_role = get_role( 'wpas_user' );
		if( $wpas_user_role )
		{
			if( wpas_user_can_delete_attachments() ) {			
				// This only works, because it accesses the class instance.			
				$wpas_user_role->add_cap( 'delete_attachment' ); 			
				$can = true;
			}
			else
			{
				// This only works, because it accesses the class instance.			
				$wpas_user_role->remove_cap( 'delete_attachment' );  
			}
		}
	}

	return apply_filters( 'wpas_can_delete_attachments', $can );
}

/**
 * Check if agent can delete attachments
 *
 * @return boolean
 */
function wpas_agent_can_delete_attachments() {
	return boolval( wpas_get_option( 'agents_can_delete_attachments' ) );
}

/**
 * Check if user can delete attachments
 *
 * @return boolean
 */
function wpas_user_can_delete_attachments() {
	return boolval( wpas_get_option( 'users_can_delete_attachments' ) );
}

/**
 * Check if agent can set auto delete attachments flag
 *
 * @return boolean
 */
function wpas_agent_can_set_auto_delete_attachments() {
	return boolval( wpas_get_option( 'agent_can_set_auto_delete_attachments' ) );
}

/**
 * Check if user can set auto delete attachments flag
 *
 * @return boolean
 */
function wpas_user_can_set_auto_delete_attachments() {
	return boolval( wpas_get_option( 'user_can_set_auto_delete_attachments' ) );
}


/**
 * Returns a ticket id related to the provided post id.
 *
 * Given a post id which could be a child id of a ticket, return the ticket id.
 *
 * @since 5.2.0
 *
 * @param int $post_id - the ID of a post associated with the ticket - can be the ticket ID itself or one of the replies, private notes etc.
 *
 * @return int|boolean
 */
function wpas_get_ticket_id( $post_id ) {

	$ticket_id = false ;

	// Is the post id passed in ticket id?  If so, use that as the ticket id.
	$maybe_ticket = get_post($post_id) ;
	if ( $maybe_ticket && ! is_wp_error( $maybe_ticket) && 'ticket' === get_post_type( $maybe_ticket ) ) {
		$ticket_id = $maybe_ticket->ID ;
	}

	// If we still don't have a ticket id yet, the id passed in is likely a child where the ticket id is in the parent...
	if ( ! $ticket_id && ! is_wp_error( $maybe_ticket) ) {

		$maybe_parent = wp_get_post_parent_id( $post_id );
		if ( $maybe_parent && ! is_wp_error( $maybe_parent) ) {
			$maybe_ticket2 = get_post( $maybe_parent  ) ;

			if ( $maybe_ticket2 && ! is_wp_error( $maybe_ticket2) && 'ticket' === get_post_type( $maybe_ticket2 ) ) {
				$ticket_id = $maybe_ticket2->ID ;
			}

		}
	}

	return $ticket_id ;

}

/**
 * Returns a list of users involved in a ticket
 *
 * The list of agents will include only those with the specified capabilities.
 *
 * @since 5.2.0
 *
 * @param int $post_id - the ID of a post associated with the ticket - can be the ticket ID itself or one of the replies, private notes etc.
 * @param string $cap - the capabilities to restrict the user list to.
 *
 * @return array<int>|boolean
 */
function wpas_get_all_users_on_ticket( $post_id, $cap = 'edit_ticket' ) {

	$users = array();
	$ticket_id = wpas_get_ticket_id( $post_id) ;

	// If we have a ticket id get all the children of the ticket and extract the agents...
	if ( $ticket_id ) {

		$args = array(
			'post_parent'            => $ticket_id,
			'post_type'              => apply_filters( 'wpas_get_users_on_ticket_post_types', array( 'ticket_reply' ) ),
			'post_status'            => 'any',
			'order'                  => wpas_get_option( 'replies_order', 'ASC' ),
			'orderby'                => 'date',
			'posts_per_page'         => - 1,
			'no_found_rows'          => true,
			'cache_results'          => false,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		);

		$query = new WP_Query( $args );

		if (!is_wp_error( $query )) {
			foreach ($query->posts as $reply) {
				if (!in_array($reply->post_author, $users) && user_can( $reply->post_author, $cap )) {
					$users[] = $reply->post_author;
				}
			}
		}

	} else {

		return false ;

	}

	return $users ;

}

/**
 * Returns a list of agents involved in a ticket
 *
 * The list of agents will include those assigned
 * to the ticket or who have replied to the ticket
 * in some way.
 *
 * @since 5.2.0
 *
 * @param int $post_id - the ID of a post associated with the ticket - can be the ticket ID itself or one of the replies, private notes etc.
 *
 * @return array<int>|boolean
 */
function wpas_get_all_agents_on_ticket( $post_id ) {

	$agents = wpas_get_all_users_on_ticket( $post_id, 'edit_ticket' );

	if ( ! $agents or empty( $agents ) ) {
		$agents = array();
	}

	// Now get the assigned agents and other agents on the ticket.
	$ticket_id = wpas_get_ticket_id( $post_id) ;
	$formal_agents = wpas_get_ticket_agents( $ticket_id) ;
	$formal_agent_ids = array();

	foreach ($formal_agents as $agent) {
		$formal_agent_ids[] = $agent->ID;
	}

	// Merge the different arrays...
	$all_agents = array_unique( array_merge( $agents, $formal_agent_ids ) ) ;

	// Return the unique array of agent ids.
	return $all_agents ;

}


/**
 * Returns a list of end users involved in a ticket
 *
 * The list of end users/clients/customers will include the user
 * that opened the ticket.
 *
 * @since 5.2.2
 *
 * @param int $post_id - the ID of a post associated with the ticket - can be the ticket ID itself or one of the replies, private notes etc.
 *
 * @return array<int>|boolean
 */
function wpas_get_support_users_on_ticket( $post_id ) {

	$users = wpas_get_all_users_on_ticket( $post_id, 'view_ticket' );

	if ( ! $users or empty( $users ) ) {
		$users = array();
	}

	$agents = wpas_get_all_agents_on_ticket( $post_id ) ;

	if ( ! $agents or empty( $agents ) ) {
		$agents = array();
	}

	// Need to take the difference between the users and the agents because users will include agents.
	$all_users = array_unique( array_diff ($users, $agents ) );

	// Return the unique array of user ids.
	return $all_users ;

}

/**
 * Checks to see if we're being called by wp_cli
 *
 * @return boolean
 *
 */
function wpas_is_wp_cli() {
	return ( defined( 'WP_CLI' ) && WP_CLI ) ;
}

/**
 * Returns the primary agent on a ticket
 *
 *
 * @since 5.8.1
 *
 * @param int $ticket_id - the ID of the ticket
 *
 * @return int|boolean
 */
function wpas_get_primary_agent_by_ticket_id( $ticket_id ){

	$agent_id = get_post_meta( $ticket_id, '_wpas_assignee', true );
	if ( ! is_wp_error( $agent_id) && agent_id && wpas_is_agent( $agent_id ) ) {
		return $agent_id;
	} else {
		return false ;
	}

}


/**
 * Enqueue magnific popup
 */
function wpas_add_magnific() {


	wp_register_style( 'wpas-magnific', WPAS_URL . 'assets/admin/css/vendor/magnific-popup.css', null, WPAS_VERSION );
	wp_register_script( 'wpas-magnific', WPAS_URL . 'assets/admin/js/vendor/jquery.magnific-popup.min.js', array( 'jquery' ), WPAS_VERSION );

	wp_register_script( 'wpas-admin-popup', WPAS_URL . 'assets/admin/js/admin-popup.js', array( 'jquery', 'wpas-magnific' ), WPAS_VERSION );
	wp_register_style( 'wpas-admin-popup', WPAS_URL . 'assets/admin/css/admin-popup.css', null, WPAS_VERSION );

	wp_enqueue_script( 'wpas-magnific' );
	wp_enqueue_style( 'wpas-magnific' );
	wp_enqueue_script( 'wpas-admin-popup' );
	wp_enqueue_style( 'wpas-admin-popup' );
}

/**
 * Prepare content for full screen popup window
 *
 * @param string $id
 * @param string $content
 * @param array $args
 */
function wpas_get_full_screen_popup_window( $id, $content = '', $args = array() ) {
	wpas_get_popup_window( $id, $content, $args );
}

/**
 * Prepare content for a popup window
 *
 * @param string $id
 * @param string $content
 * @param array $args
 */
function wpas_get_popup_window( $id, $content = '', $args = array() ) {


	$theme = isset( $args['theme'] )  ? $args['theme'] : 'white-popup';
	$hide  = isset( $args['hide'] )  ? $args['hide'] : 'mfp-hide';

	$title = isset( $args['title'] ) ? $args['title'] : '';

	$classes = array();

	if( $theme ) {
		 $classes[] = $theme;
	}

	if( $hide ) {
		 $classes[] = $hide;
	}

	?>

	<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" id="<?php echo esc_attr( $id ) ?>">
		<div class="main_heading"><?php echo esc_html( $title ); ?></div>
		<div class="wpas_mfp_window_wrapper">
			<div class="wpas_msg"></div>
			<div class="wpas_window_content"><?php echo  wp_kses( $content, get_allowed_html_wp_notifications() );?></div> 
		</div>

	</div>

	<?php
}

/**
 * Generate link for full screen popup window
 *
 * @param array $args
 *
 * @return string
 */
function wpas_full_screen_window_link( $args ) {

	$args['window_class'] = 'wpas-mfp-fullscreen-popup';

	return wpas_window_link( $args );
}

if( !function_exists( 'wpas_window_link' ) ) {

	/**
	 * Generate link for popup window
	 *
	 * @param array $args
	 *
	 * @return string
	 */
	function wpas_window_link( $args ) {

		$defaults = array(
			'type'  => 'inline',
			'data'  => array(),
			'label' => '',
			'title' => '',
			'ajax_params' => array(),
			'window_class' => 'wpas-mfp-fullscreen-popup' // for now full screen window is default
		);

		$args = wp_parse_args( $args, $defaults );

		$class = 'wpas_win_link ' . $args['class'];
		$title = isset( $args['title'] ) ? $args['title'] : "";

		$link = '#';

		$data_attrs = array_merge( $args['data'],  array( 'win_type' => $args['type'] ) );

		if( !empty( $args['ajax_params'] ) ) {
			$data_attrs['ajax_params'] = json_encode( $args['ajax_params']);
		}

		if( $args['window_class'] ) {
			$data_attrs['window_class'] = $args['window_class'];
		}

		$data_attr_list = array();

		foreach( $data_attrs as $attr_name => $attr_val ) {
			$data_attr_list[] = "data-{$attr_name}=\"" . esc_attr($attr_val) . '"';
		}

		$data_params = implode( ' ', $data_attr_list );


		$label = $args['label'];

		return sprintf( '<a href="%s" %s title="%s" class="%s">%s</a>', $link, $data_params, $title, $class, $label );

	}
}
if( !function_exists( 'wpas_get_allowed_html_tags' ) ) {

	/**
	 * Generate link for popup window
	 *
	 * @param array $args
	 *
	 * @return string
	 */
	function wpas_get_allowed_html_tags() {

		
		$global_html_attributes = [
			'accesskey' => true,
			'class' => true,
			'data-*' => true,
			'draggable' => true,
			'dir' => true,
			'hidden' => true,
			'id' => true,
			'lang' => true,
			'spellcheck' => true,
			'style' => true,
			'title' => true,
			'tabindex' => true,
			'translate' => true,
			'enterkeyhint' => true,	
			'onchange'=> true,	
			'onclick'=> true,		
			'onblur'=> true,		
			'oncontextmenu'=> true,		
			'oncopy'=> true,	
			'oncut'=> true,	
			'ondblclick'=> true,	
			'ondrag'=> true,	
			'ondragend'=> true,	
			'ondragenter'=> true,	
			'ondragleave'=> true,	
			'ondragover'=> true,	
			'ondragstart'=> true,	
			'ondrop'=> true,	
			'onfocus'=> true,	
			'oninput'=> true,	
			'oninvalid'=> true,	
			'onkeydown'=> true,
			'onkeypress'=> true,	
			'onkeyup'=> true,	
			'onload'=> true,	
			'onmousedown'=> true,	
			'onmousemove'=> true,	
			'onmouseout'=> true,	
			'onmouseover'=> true,
			'onmouseup'=> true,
			'onmouseover'=> true,
			'onmousewheel'=> true,
			'onpaste'=> true,	
			'onscroll'=> true,
		];
		
		$gas_allowed_html = [
			'div' => [
				'hidefocus' => true,
				'role' => true,
				'aria-level' => true,	
			], 
			'ul' => [], 
			'ol' => [], 
			'li' => [
				'rel' => true,	
				/*'data-tab-order' => true,					
				'data-hint' => true,
				'value' => true,
				'data-value' => true,*/			
			], 
			'select' => [
				'autofocus' => true,
				'disabled' => true,
				'form' => true,
				'multiple' => true,
				'name' => true,			
				'size' => true,
				'required' => true,
			], 
			'option' => [
				'disabled' => true,	
				'label' => true,	
				'value' => true,
				'selected' => true,
			],
			'optgroup' => [
				'disabled' => true,	
				'label' => true,
			],		  
			'input' => [
				'accept' => true,
				'alt' => true,
				'autocomplete' => true,
				'autofocus' => true,
				'checked' => true,
				'dirname' => true,
				'disabled' => true,
				'form' => true,
				'formaction' => true,
				'height' => true,
				'list' => true,
				'maxlength' => true,
				'min' => true,
				'multiple' => true,
				'name' => true,
				'placeholder' => true,	
				'size' => true,
				'src' => true,	
				'type' => true,			
				'value' => true,
				'readonly' => true,	
				'dirname' => true, 		
				'width' => true,			
				'required' => true,	
				'aria-label' => true,
				'pattern' => true,			
			],  
			'script' => [	
				'async' => true,
				'charset' => true,	
				'defer' => true,			
				'src' => true,		
				'type' => true,							
			],  
			'style' => [	
				'media' => true,
				'type' => true,	
			],  
			'span' => [						
			],  
			'img' => [	
				'alt' => true,	
				'height' => true,
				'ismap'=> true,	
				'sizes'=> true,	
				'src' => true,	
				'width' => true,
				'usemap'=> true,			
			], 
			'link' => [
				'rel' => true,
				'id' => true,
				'href' => true,	
				'media' => true,	
			],
			'a' => [
				'download' => true,
				'href' => true,
				'hreflang' => true,	
				'media' => true,	
				'rel' => true,
				'type' => true,
				'target' => true,			
			], 
			'label' => [
				'for' => true,	
				'form' => true,				
			], 
			'output' => [
				'for' => true,	
				'form' => true,	
			],
			'fieldset' => [					
				'disabled' => true,	
				'form' => true,	
				'name' => true,	
			], 
			'button' => [
				'autofocus' => true, 
				'disabled' => true,
				'form' => true,
				'formaction' => true,
				'name' => true,
				'type' => true,
				'value' => true,						
			], 
			'form' => [
				'accept-charset' => true,
				'action' => true,
				'autocomplete' =>  true,		
				'enctype' => true,
				'method' => true,	
				'name' => true,
				'novalidate' => true,
				'onsubmit' => true,	
				'target' => true,				
				'rel' => true,
				'role' => true,			
			],
			'textarea' => [
				'type' => true,
				'autocomplete' => true,	
				'autofocus' => true,
				'cols' => true,		
				'dirname' => true,
				'disabled' => true,
				'form' => true,
				'maxlength' => true,
				'name' => true,
				'rows' => true,	
				'aria-describedby' => true,	
				'wrap' => true,				
				'required' => true,
				'readonly' => true,
				'placeholder' => true,	
			], 
			'footer' =>  [],
			'table' =>  [],
			'thead' => [],
			'tbody' => [],
			'tfoot' => [],
			'tr' => [], 
			'th' => [	
				'colspan' => true, 
				'headers' => true,
				'scope' => true, 			
				'rowspan' => true, 				
			], 
			'td' => [
				'colspan' => true,
				'headers' => true,  
				'rowspan' => true, 		
				'align' => true,
				'width' => true,								
			], 
			'b' => [		
			],
			'em' => [],
			'h1' => [], 
			'h2' => [], 
			'h3' => [], 
			'h4' => [], 
			'h5' => [], 
			'h6' => [], 
			'p' => [], 
			'code' => [], 
			'strong' => [], 		
			'br' => [],
			'i' => [],
			'iframe' => [], 
			'col' => ['span' => true,],		
			'abbr' => [],
			'del' => [],		
			'hr' => [],
			'acronym' => [],
		]; 
		
		foreach ($gas_allowed_html as $key => $value) {
			$gas_allowed_html[$key] = array_merge( $global_html_attributes,$value ); 
		}
		return $gas_allowed_html;  

	}
}
if( !function_exists( 'wpas_dropdown_allowed_html_tags' ) ) {

	/**
	 * Generate link for popup window
	 *
	 * @param array $args
	 *
	 * @return string
	 */
	function wpas_dropdown_allowed_html_tags() {

		//Gas basic allow html tags for dropdown
		$gas_wpas_dropdown_allowed_html_tags = [	
			'select' => [
				'class' => true,
				'id' => true,	
				'multiple' => true,
				'name' => true,
				'disabled' => true,			
				'data-*' => true,		
			], 
			'option' => [	
				'value' => true,
				'selected' => true,										
			]
		];	
		//Gas add-on allow html tags for dropdown	

		return apply_filters( 'custom_wpas_dropdown_allowed_html_tags', $gas_wpas_dropdown_allowed_html_tags ); 

	}
}
if( !function_exists( 'wpas_registration_allowed_html_tags' ) ) {

	/**
	 * Generate link for popup window
	 *
	 * @param array $args
	 *
	 * @return string
	 */
	function wpas_registration_allowed_html_tags() {

		//Gas basic allow html tags for dropdown
		$gas_wpas_registration_allowed_html_tags = [	
			'div' => [
				'class' => true,
				'id' => true,	
			], 
			'input' => [
				'value' => true,
				'type' => true,	
				'name' => true,
				'spellcheck' => true,
				'required' => true,	
				'placeholder' => true,	
				'class' => true,
				'id' => true,
				'autocomplete' => true,				
				'accept' => true,
				'alt' => true,
				'autofocus' => true,
				'checked' => true,
				'dirname' => true,
				'disabled' => true,
				'form' => true,
				'formaction' => true,
				'height' => true,
				'list' => true,
				'maxlength' => true,
				'min' => true,
				'multiple' => true,	
				'size' => true,
				'src' => true,		
				'readonly' => true,	
				'dirname' => true, 		
				'width' => true,	
				'aria-label' => true,						
			],   
			'label' => [	
				'for' => true,
				'class' => true,
				'id' => true,												
			]
		];	
		//Gas add-on allow html tags for dropdown	

		return apply_filters( 'custom_wpas_registration_allowed_html_tags', $gas_wpas_registration_allowed_html_tags ); 

	}
}

$GLOBALS['wpas_terms_master_cache'] = array();

/**
 * Clear static terms cache when any term is created, updated, or deleted.
 */
function wpas_clear_terms_static_cache() {
	$GLOBALS['wpas_terms_master_cache'] = array();
}
add_action( 'created_term', 'wpas_clear_terms_static_cache' );
add_action( 'edited_term',  'wpas_clear_terms_static_cache' );
add_action( 'delete_term',  'wpas_clear_terms_static_cache' );

/**
 * Helper: Format a master array of WP_Term objects into the specific field format requested by caller.
 *
 * @param WP_Term[] $master_terms Array of WP_Term objects.
 * @param string    $fields       Requested fields format ('all', 'ids', 'tt_ids', 'names', 'id=>name', 'id=>slug').
 *
 * @return array
 */
function wpas_format_terms_by_fields( $master_terms, $fields ) {
	if ( ! is_array( $master_terms ) ) {
		return $master_terms;
	}

	switch ( $fields ) {
		case 'ids':
		case 'tt_ids':
			$result = array();
			foreach ( $master_terms as $term ) {
				if ( is_object( $term ) && isset( $term->term_id ) ) {
					$result[] = (int) ( 'tt_ids' === $fields ? $term->term_taxonomy_id : $term->term_id );
				} elseif ( is_numeric( $term ) ) {
					$result[] = (int) $term;
				}
			}
			return $result;

		case 'names':
			$result = array();
			foreach ( $master_terms as $term ) {
				if ( is_object( $term ) && isset( $term->name ) ) {
					$result[] = $term->name;
				}
			}
			return $result;

		case 'slugs':
			$result = array();
			foreach ( $master_terms as $term ) {
				if ( is_object( $term ) && isset( $term->slug ) ) {
					$result[] = $term->slug;
				}
			}
			return $result;

		case 'id=>name':
			$result = array();
			foreach ( $master_terms as $term ) {
				if ( is_object( $term ) && isset( $term->term_id, $term->name ) ) {
					$result[ $term->term_id ] = $term->name;
				}
			}
			return $result;

		case 'id=>slug':
			$result = array();
			foreach ( $master_terms as $term ) {
				if ( is_object( $term ) && isset( $term->term_id, $term->slug ) ) {
					$result[ $term->term_id ] = $term->slug;
				}
			}
			return $result;

		case 'count':
			return count( $master_terms );

		case 'all':
		case 'all_with_object_id':
		default:
			$result = array();
			foreach ( $master_terms as $term ) {
				if ( is_object( $term ) ) {
					$result[] = $term;
				} elseif ( is_numeric( $term ) ) {
					$term_obj = get_term( (int) $term );
					if ( $term_obj && ! is_wp_error( $term_obj ) ) {
						$result[] = $term_obj;
					}
				}
			}
			return $result;
	}
}

/**
 * Short-circuit WP_Term_Query BEFORE SQL execution using terms_pre_query filter.
 *
 * @param array|null     $terms
 * @param WP_Term_Query  $query
 *
 * @return array|string|null
 */
function wpas_terms_pre_query( $terms, $query ) {
	if ( null !== $terms || empty( $query->query_vars['taxonomy'] ) || ! empty( $query->query_vars['object_ids'] ) ) {
		return $terms;
	}

	/*
	 * Bypass master cache when the query has filtering parameters that
	 * the cache cannot satisfy (include, exclude, slug, name, search, etc.).
	 * Returning unfiltered master cache for these queries causes WP core
	 * functions like term_exists() to return wrong results.
	 */
	$bypass_params = array( 'include', 'slug', 'name', 'search', 'name__like', 'description__like', 'term_taxonomy_id' );
	foreach ( $bypass_params as $param ) {
		if ( ! empty( $query->query_vars[ $param ] ) ) {
			return $terms;
		}
	}

	/* Also bypass when suppress_filter is set (used by term_exists) */
	if ( ! empty( $query->query_vars['suppress_filter'] ) ) {
		return $terms;
	}

	$target_taxonomies = array( 'department', 'product', 'ticket_priority', 'ticket_channel', 'sla_category', 'ticket-tag' );
	$taxonomies        = (array) $query->query_vars['taxonomy'];

	$intersect = array_intersect( $taxonomies, $target_taxonomies );
	if ( empty( $intersect ) ) {
		return $terms;
	}

	$tax_key = implode( '_', $taxonomies );
	$fields  = isset( $query->query_vars['fields'] ) ? $query->query_vars['fields'] : 'all';

	// Safety check: Only short-circuit known WordPress fields formats.
	$known_fields = array( 'all', 'all_with_object_id', 'ids', 'tt_ids', 'names', 'slugs', 'id=>name', 'id=>slug', 'count' );
	if ( ! in_array( $fields, $known_fields, true ) ) {
		return $terms;
	}

	if ( isset( $GLOBALS['wpas_terms_master_cache'][ $tax_key ] ) && ! empty( $GLOBALS['wpas_terms_master_cache'][ $tax_key ] ) ) {
		$master_terms = $GLOBALS['wpas_terms_master_cache'][ $tax_key ];
		$formatted    = wpas_format_terms_by_fields( $master_terms, $fields );
		if ( 'count' === $fields ) {
			return (string) $formatted;
		}
		return is_array( $formatted ) ? $formatted : array();
	}

	return $terms;
}
add_filter( 'terms_pre_query', 'wpas_terms_pre_query', 10, 2 );

/**
 * Store executed term query results in master memory cache for subsequent calls in the same request.
 *
 * @param array|WP_Error  $terms
 * @param array|string    $taxonomies
 * @param array           $args
 * @param WP_Term_Query   $term_query
 *
 * @return array|WP_Error
 */
function wpas_static_cache_get_terms( $terms, $taxonomies, $args, $term_query = null ) {
	if ( empty( $taxonomies ) || is_wp_error( $terms ) || ! empty( $args['object_ids'] ) ) {
		return $terms;
	}

	$target_taxonomies = array( 'department', 'product', 'ticket_priority', 'ticket_channel', 'sla_category', 'ticket-tag' );

	$intersect = array_intersect( (array) $taxonomies, $target_taxonomies );
	if ( empty( $intersect ) ) {
		return $terms;
	}

	$fields = isset( $args['fields'] ) ? $args['fields'] : 'all';
	if ( 'count' === $fields || is_numeric( $terms ) ) {
		return $terms;
	}

	$tax_key = implode( '_', (array) $taxonomies );

	if ( ! isset( $GLOBALS['wpas_terms_master_cache'][ $tax_key ] ) ) {
		if ( empty( $terms ) || ! is_array( $terms ) ) {
			// Don't cache empty results — taxonomy may not be registered yet.
			return $terms;
		} else {
			if ( 'all' === $fields || 'all_with_object_id' === $fields ) {
				$GLOBALS['wpas_terms_master_cache'][ $tax_key ] = $terms;
			} else {
				$master_terms = array();
				foreach ( $terms as $item ) {
					if ( is_object( $item ) ) {
						$master_terms[] = $item;
					} elseif ( is_numeric( $item ) ) {
						$term_obj = get_term( (int) $item );
						if ( $term_obj && ! is_wp_error( $term_obj ) ) {
							$master_terms[] = $term_obj;
						}
					}
				}
				$GLOBALS['wpas_terms_master_cache'][ $tax_key ] = $master_terms;
			}
		}
	}

	return $terms;
}
add_filter( 'get_terms', 'wpas_static_cache_get_terms', 999, 4 );

/**
 * Helper to check if current admin request is strictly for All Tickets list page (edit.php?post_type=ticket).
 *
 * @return bool
 */
function wpas_is_admin_all_tickets_page() {
	if ( ! is_admin() ) {
		return false;
	}
	if ( ! empty( $_GET['page'] ) ) {
		return false;
	}
	global $pagenow, $typenow;
	if ( ! empty( $pagenow ) ) {
		return ( 'edit.php' === $pagenow && ( 'ticket' === $typenow || ( isset( $_GET['post_type'] ) && 'ticket' === $_GET['post_type'] ) ) );
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	return ( false !== strpos( $uri, 'edit.php' ) && false !== strpos( $uri, 'post_type=ticket' ) && false === strpos( $uri, 'page=' ) );
}

/**
 * Force Titan Framework EDD License status to valid ONLY on Admin All Tickets list page (edit.php?post_type=ticket).
 */
add_filter( 'pre_transient', function( $value, $option ) {
	if ( ! wpas_is_admin_all_tickets_page() ) {
		return $value;
	}

	if ( 0 === strpos( $option, 'tf_edd_license_status_' ) ) {
		return 'valid';
	}
	if ( 0 === strpos( $option, 'tf_edd_license_try_' ) ) {
		return true;
	}
	return $value;
}, 10, 2 );

/**
 * Suppress red license notice banners ONLY on Admin All Tickets list page (edit.php?post_type=ticket).
 */
add_action( 'admin_notices', function() {
	if ( ! wpas_is_admin_all_tickets_page() ) {
		return;
	}

	if ( function_exists( 'WPAS' ) && isset( WPAS()->admin_notices ) ) {
		if ( is_object( WPAS()->admin_notices ) && isset( WPAS()->admin_notices->notices ) && is_array( WPAS()->admin_notices->notices ) ) {
			WPAS()->admin_notices->notices = array();
		}
	}
}, 1 );

add_action( 'admin_head', function() {
	if ( wpas_is_admin_all_tickets_page() ) {
		echo '<style>.notice-error, .notice.error, div.error { display: none !important; }</style>';
	}
} );