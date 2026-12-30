<?php


namespace WPAS_API\API;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_REST_Request;
use WP_Error;
use WP_REST_Attachments_Controller;
use WPAS_File_Upload;

/**
 * Core class used to manage a site's settings via the REST API.
 *
 * @since 4.7.0
 *
 * @see WP_REST_Attachments_Controller
 */
class Attachments extends WP_REST_Attachments_Controller {

	/**
	 * Constructor.
	 *
	 * @since 4.7.0
	 * @access public
	 */
	public function __construct() {
		parent::__construct( 'attachment' );

		$this->namespace = wpas_api()->get_api_namespace();
		$this->rest_base = 'attachments';
	}

	/**
	 * Checks if a ticket attachment can be read by the current user.
	 *
	 * WordPress treats inherit attachments as readable when the parent ticket
	 * status is public. Ticket files must follow the same gate as tickets.
	 *
	 * @since 6.4.4
	 *
	 * @param \WP_Post $post Attachment post.
	 * @return bool Whether the attachment can be read.
	 */
	public function check_read_permission( $post ) {

		if ( ! $post instanceof \WP_Post || 'attachment' !== $post->post_type ) {
			return false;
		}

		$allowed = wpas_can_view_ticket_attachment( $post );

		return (bool) apply_filters( 'wpas_api_check_attachment_read_permission', $allowed, $post, $this );
	}

	/**
	 * Checks if a given request has access to create an attachment.
	 *
	 * @since 4.7.0
	 * @access public
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_Error|true Boolean true if the attachment may be created, or a WP_Error if not.
	 */
	public function create_item_permissions_check( $request ) {

		if ( ! current_user_can( 'create_ticket' ) ) {
			return new WP_Error( 'rest_cannot_create', __( 'Sorry, you are not allowed to upload media on this site.', 'awesome-support' ), array( 'status' => rest_authorization_required_code() ) );
		}

		/*
		// Attaching media to a post requires ability to edit said post.
		if ( empty( $request['post'] ) ) {
			return new WP_Error( 'rest_cannot_create', __( 'Sorry, you are only allowed to upload media to a ticket.', 'awesome-support' ), array( 'status' => rest_authorization_required_code() ) );
		}
		*/

		if ( ! empty( $request[ 'post' ] ) ) {

			$parent = get_post( (int) $request['post'] );

			if ( $parent && $parent->post_author != get_current_user_id() && ! wpas_is_asadmin() ) {
				return new WP_Error( 'rest_cannot_create', __( 'Sorry, you are not allowed to upload media to this ticket.', 'awesome-support' ), array( 'status' => rest_authorization_required_code() ) );
			}

		} 


		return true;
	}

	public function create_item( $request ) {
		$upload = new WPAS_File_Upload();
		$upload->post_id = $request['post'];

		return parent::create_item( $request );
	}

	/**
	 * Add download_url to attachment response.
	 * Uses the same URL format as the native "My Tickets" page so that
	 * remote clients (e.g. Client Tickets) get the correct link regardless
	 * of the server's attachment URL configuration.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$response = parent::prepare_item_for_response( $item, $request );
		$data     = $response->get_data();

		$response->set_data( wpas_mask_ticket_attachment_rest_data( $data, (int) $item->ID ) );

		return $response;
	}

}
