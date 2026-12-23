<?php
/**
 * Plugin class.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

namespace Creel;

defined( 'ABSPATH' ) || exit;

/**
 * Connects creel's parts to WordPress.
 */
final class Plugin {

	/**
	 * This copy of creel's release number, such as 0.6.0, from the Version in creel.php's header.
	 */
	public static function release(): string {
		static $release = null;
		if ( null === $release ) {
			$release = (string) get_file_data( CREEL_FILE, array( 'version' => 'Version' ) )['version'];
		}

		return $release;
	}

	/**
	 * Hooks creel into WordPress. Called once, when creel.php loads.
	 */
	public static function boot(): void {
		// Visitors get pages, not data: creel's types answer only its editors in REST.
		add_filter( 'register_post_type_args', array( Rest_Lockdown::class, 'lock_post_type' ), 10, 2 );
		add_filter( 'register_taxonomy_args', array( Rest_Lockdown::class, 'lock_taxonomy' ), 10, 2 );
		add_filter( 'rest_post_search_query', array( Rest_Lockdown::class, 'leave_out_of_post_search' ) );
		add_filter( 'rest_term_search_query', array( Rest_Lockdown::class, 'leave_out_of_term_search' ) );
		add_filter( 'rest_queried_resource_route', array( Rest_Lockdown::class, 'leave_out_of_head_links' ) );
		add_filter( 'rest_attachment_query', array( Rest_Lockdown::class, 'leave_out_of_media_list' ) );
		add_filter( 'rest_comment_query', array( Rest_Lockdown::class, 'leave_out_of_comment_list' ) );
		add_filter( 'rest_request_before_callbacks', array( Rest_Lockdown::class, 'refuse_media_to_non_editors' ), 10, 3 );

		// Who will see the output being made: a page's visitor, a feed's or REST's reader, an editor.
		add_filter( 'rest_request_before_callbacks', array( Output_Context::class, 'note_answer_start' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( Output_Context::class, 'note_answer_end' ) );

		// WordPress's own public outputs see locations and species as Public_View gives them.
		foreach ( array( Public_Terms::locations(), Public_Terms::species() ) as $public_terms ) {
			add_filter( 'request', array( $public_terms, 'refuse_unseen_addresses' ) );
			add_filter( 'terms_clauses', array( $public_terms, 'leave_unseen_out_of_term_queries' ), 10, 3 );
		}
		add_action( 'pre_get_posts', array( Public_Locations::class, 'leave_hidden_catches_out_of_lists' ) );
		add_filter( 'get_the_terms', array( Public_Locations::class, 'show_records_locations' ), 10, 3 );
		add_action( 'template_redirect', array( Species_Visibility::class, 'redirect_merged_addresses' ) );
		add_filter( 'get_post_status', array( Species_Visibility::class, 'status_of_photo' ), 10, 2 );

		// The Catches page's filters are its own, never WordPress's date archive.
		add_filter( 'request', array( Catches_Page::class, 'leave_filters_out_of_query' ) );

		// Catches: the data layer.
		add_action( 'init', array( Catches::class, 'register' ) );
		add_action( 'init', array( Conditions::class, 'register' ) );
		add_action( 'init', array( Conditions_Queue::class, 'register' ) );
		add_action( Conditions_Queue::JOB, array( Conditions_Queue::class, 'run' ) );
		add_action( 'untrashed_post', array( Conditions_Queue::class, 'resume' ) );
		add_action( 'init', array( Species::class, 'register' ) );
		add_action( 'init', array( Locations::class, 'register' ) );
		add_filter( 'wp_insert_post_data', array( Catches::class, 'derive_post_fields' ), 10, 2 );
		add_action( 'save_post_' . Catches::POST_TYPE, array( Catches::class, 'write_declared_changes' ) );
		add_action( 'rest_api_init', array( Catch_Rest::class, 'register_fields' ) );
		add_filter( 'rest_pre_insert_' . Catches::POST_TYPE, array( Catch_Rest::class, 'check_and_declare_save' ), 10, 2 );
		add_filter( 'rest_' . Catches::POST_TYPE . '_query', array( Catch_Rest::class, 'order_ties_by_id' ) );
		add_action( 'set_object_terms', array( Catches::class, 'keep_one_term' ), 10, 4 );
		add_action( 'set_object_terms', array( Catches::class, 'drop_hand_pick' ), 20, 6 );
		add_filter( 'close_comments_for_post_types', array( Catches::class, 'close_old_comments' ) );

		// Fishing sessions: the data layer.
		add_action( 'init', array( Sessions::class, 'register' ) );
		add_filter( 'wp_insert_post_data', array( Sessions::class, 'derive_post_fields' ), 10, 2 );
		add_action( 'save_post_' . Sessions::POST_TYPE, array( Sessions::class, 'write_declared_changes' ) );
		// A location renamed anywhere, such as on the Locations screen, renames its sessions.
		add_action( 'edited_' . Locations::TAXONOMY, array( Sessions::class, 'remake_titles' ), 20 );
		add_action( 'wp_trash_post', array( Sessions::class, 'let_go_of_catches' ) );
		add_action( 'before_delete_post', array( Sessions::class, 'let_go_of_catches' ) );
		add_action( 'rest_api_init', array( Session_Rest::class, 'register_fields' ) );
		add_filter( 'close_comments_for_post_types', array( Sessions::class, 'close_old_comments' ) );
		add_filter( 'post_thumbnail_id', array( Public_View::class, 'show_session_cover' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . Sessions::POST_TYPE, array( Session_Rest::class, 'check_and_declare_save' ), 10, 2 );
		add_action( Catches::REMAKE_CELLS, array( Catches::class, 'remake_cells' ) );

		// A catch's or session's files.
		add_action( 'init', array( Record_Files::class, 'register' ) );
		add_action( 'delete_attachment', array( Record_Files::class, 'let_go_of_file' ) );
		add_action( 'delete_attachment', array( Sessions::class, 'take_out_of_stories' ) );
		add_action( 'delete_attachment', array( Videos::class, 'delete_poster' ) );
		add_action( 'before_delete_post', array( Record_Files::class, 'delete_with_record' ) );
		add_filter( 'get_post_status', array( Record_Files::class, 'status_of_file' ), 10, 2 );

		// Catches and sessions are a draft or published: never Password protected or Private.
		add_filter( 'wp_insert_post_data', array( Record_Visibility::class, 'keep_a_draft' ), 9 );
		add_filter( 'quick_edit_statuses', array( Record_Visibility::class, 'leave_out_private' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( Record_Visibility::class, 'hide_choices' ) );
		// When each catch and session was first published: its place in the feed.
		add_action( 'init', array( First_Published::class, 'register' ) );
		add_action( 'transition_post_status', array( First_Published::class, 'note' ), 10, 3 );

		// Gear: the data layer.
		add_action( 'init', array( Gear::class, 'register' ) );
		add_filter( 'wp_insert_post_data', array( Gear::class, 'derive_post_fields' ), 10, 2 );
		add_action( 'save_post_' . Gear::POST_TYPE, array( Gear::class, 'write_declared_changes' ) );
		add_filter( 'request', array( Gear::class, 'refuse_front_end_addresses' ) );
		add_action( 'rest_api_init', array( Gear_Rest::class, 'register_fields' ) );
		add_filter( 'rest_pre_insert_' . Gear::POST_TYPE, array( Gear_Rest::class, 'check_and_declare_save' ), 10, 2 );
		add_filter( 'rest_' . Gear::POST_TYPE . '_collection_params', array( Gear_Rest::class, 'add_retired_param' ) );
		add_filter( 'rest_' . Gear::POST_TYPE . '_query', array( Gear_Rest::class, 'apply_retired_param' ), 10, 2 );
		// Gear a catch uses is never deleted, so catches keep their history.
		add_filter( 'map_meta_cap', array( Gear::class, 'refuse_deleting_in_use' ), 10, 4 );
		add_filter( 'pre_trash_post', array( Gear::class, 'refuse_removing_in_use' ), 10, 2 );
		add_filter( 'pre_delete_post', array( Gear::class, 'refuse_removing_in_use' ), 10, 2 );

		// wp-admin's lists of catches, sessions and gear: Edit always opens the editor.
		add_filter( 'quick_edit_enabled_for_post_type', array( List_Screens::class, 'turn_off_quick_edit' ), 10, 2 );
		add_action( 'wp_ajax_inline-save', array( List_Screens::class, 'refuse_quick_edit' ), 0 );
		add_action( 'load-edit.php', array( List_Screens::class, 'refuse_bulk_edit' ) );
		// All Catches' and All Sessions' Allow comments and Turn off comments.
		add_filter( 'handle_bulk_actions-edit-' . Catches::POST_TYPE, array( List_Screens::class, 'set_comments' ), 10, 3 );
		add_filter( 'handle_bulk_actions-edit-' . Sessions::POST_TYPE, array( List_Screens::class, 'set_comments' ), 10, 3 );
		add_action( 'admin_notices', array( List_Screens::class, 'render_comments_notice' ) );
		add_action( 'load-edit.php', array( List_Screens::class, 'forget_notices' ) );

		// The Gear screen: its list.
		add_action( 'admin_enqueue_scripts', array( Gear_List_Screen::class, 'enqueue_styles' ) );
		add_filter( 'bulk_actions-edit-' . Gear::POST_TYPE, array( Gear_List_Screen::class, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Gear::POST_TYPE, array( Gear_List_Screen::class, 'set_retired_in_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( Gear_List_Screen::class, 'render_set_retired_notice' ) );
		add_action( 'restrict_manage_posts', array( Gear_List_Screen::class, 'render_filters' ) );
		add_action( 'pre_get_posts', array( Gear_List_Screen::class, 'filter_and_order' ) );
		add_filter( 'manage_edit-' . Gear::POST_TYPE . '_sortable_columns', array( Gear_List_Screen::class, 'make_name_sortable' ) );
		add_filter( 'views_edit-' . Gear::POST_TYPE, array( Gear_List_Screen::class, 'add_views' ) );
		add_filter( 'manage_' . Gear::POST_TYPE . '_posts_columns', array( Gear_List_Screen::class, 'change_columns' ) );
		add_action( 'manage_' . Gear::POST_TYPE . '_posts_custom_column', array( Gear_List_Screen::class, 'render_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( Gear_List_Screen::class, 'add_row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( Gear_List_Screen::class, 'add_states' ), 10, 2 );
		add_action( 'admin_post_' . Gear_List_Screen::RETIRE, array( Gear_List_Screen::class, 'set_retired' ) );
		add_action( 'load-edit.php', array( Gear_List_Screen::class, 'forget_notices' ) );
		add_action( 'load-edit.php', array( Gear_List_Screen::class, 'keep_in_use_out_of_trash' ) );
		add_filter( 'wp_redirect', array( Gear_List_Screen::class, 'add_in_use_to_address' ) );
		add_action( 'admin_notices', array( Gear_List_Screen::class, 'render_in_use_notice' ) );

		// The edit screens of catches and sessions say why one asked to be published is a draft.
		add_filter( 'redirect_post_location', array( Publish_Notice::class, 'flag_refused_publish' ), 10, 2 );
		add_action( 'admin_notices', array( Publish_Notice::class, 'render' ) );

		// The catch and session editors, in place of WordPress's edit screen.
		add_filter( 'replace_editor', array( Record_Editor_Screen::class, 'replace_editor' ), 10, 2 );
		add_filter( 'use_block_editor_for_post_type', array( Record_Editor_Screen::class, 'use_block_editor' ), 10, 2 );
		add_action( 'admin_notices', array( Record_Editor_Screen::class, 'render_session_warning' ) );

		// The session story's Add Media window.
		add_filter( 'ajax_query_attachments_args', array( Story_Media_Window::class, 'put_session_files_first' ) );
		add_filter( 'posts_orderby', array( Story_Media_Window::class, 'order_first' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( Story_Media_Window::class, 'mark_place' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( Story_Media_Window::class, 'enqueue_script' ) );

		// Species: two never share a name, wherever one is added, and one in use is never deleted.
		add_filter( 'pre_insert_term', array( Species::class, 'refuse_names_in_use' ), 10, 2 );
		add_filter( 'map_meta_cap', array( Species::class, 'refuse_deleting_in_use' ), 10, 4 );
		add_action( 'pre_delete_term', array( Species::class, 'refuse_deleting' ), 10, 2 );

		// The Species screen: adding with the species field, editing, and merging.
		add_action( Species::TAXONOMY . '_pre_add_form', array( Species_Screen::class, 'hold_back_add_form' ) );
		add_action( Species::TAXONOMY . '_add_form', array( Species_Screen::class, 'render_add_form' ) );
		add_action( Species::TAXONOMY . '_edit_form_fields', array( Species_Screen::class, 'render_edit_fields' ) );
		add_action( 'load-edit-tags.php', array( Species_Screen::class, 'save_from_form' ) );
		add_action( 'add_attachment', array( Species_Screen::class, 'mark_photo_upload' ) );
		add_action( 'admin_notices', array( Species_Screen::class, 'render_notices' ) );
		add_filter( 'manage_edit-' . Species::TAXONOMY . '_columns', array( Species_Screen::class, 'change_columns' ) );
		add_filter( 'manage_' . Species::TAXONOMY . '_custom_column', array( Species_Screen::class, 'render_column' ), 10, 3 );
		add_filter( Species::TAXONOMY . '_row_actions', array( Species_Screen::class, 'change_row_actions' ), 10, 2 );
		add_action( 'after-' . Species::TAXONOMY . '-table', array( Species_Screen::class, 'render_list_help' ) );
		add_action( 'admin_enqueue_scripts', array( Species_Screen::class, 'enqueue_scripts' ) );

		// Locations: the Locations screen, and never deleting one in use.
		add_filter( 'map_meta_cap', array( Locations::class, 'refuse_deleting_in_use' ), 10, 4 );
		add_action( 'pre_delete_term', array( Locations::class, 'refuse_deleting' ), 10, 2 );
		add_action( Locations::TAXONOMY . '_add_form_fields', array( Location_Screen::class, 'render_add_fields' ) );
		add_action( Locations::TAXONOMY . '_edit_form_fields', array( Location_Screen::class, 'render_edit_fields' ) );
		add_action( 'created_' . Locations::TAXONOMY, array( Location_Screen::class, 'save_level' ) );
		add_action( 'edited_' . Locations::TAXONOMY, array( Location_Screen::class, 'save_level' ) );
		add_action( 'edited_' . Locations::TAXONOMY, array( Location_Screen::class, 'save_gauge' ) );
		add_action( 'admin_enqueue_scripts', array( Location_Screen::class, 'enqueue_scripts' ) );
		add_action( 'load-edit-tags.php', array( Location_Screen::class, 'merge_from_form' ) );
		add_action( 'admin_notices', array( Location_Screen::class, 'render_notices' ) );
		add_filter( 'manage_edit-' . Locations::TAXONOMY . '_columns', array( Location_Screen::class, 'add_columns' ) );
		add_filter( 'manage_' . Locations::TAXONOMY . '_custom_column', array( Location_Screen::class, 'render_column' ), 10, 3 );
		add_action( 'after-' . Locations::TAXONOMY . '-table', array( Location_Screen::class, 'render_list_help' ) );

		// The catch list.
		add_filter( 'post_row_actions', array( Catch_List_Screen::class, 'add_row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( Catch_List_Screen::class, 'add_states' ), 10, 2 );
		add_filter( 'post_states_html', array( Catch_List_Screen::class, 'add_personal_best' ), 10, 3 );
		add_action( 'admin_post_' . Catch_List_Screen::FEATURE, array( Catch_List_Screen::class, 'set_featured' ) );
		add_action( 'load-edit.php', array( Catch_List_Screen::class, 'forget_notices' ) );
		add_action( 'admin_enqueue_scripts', array( Catch_List_Screen::class, 'enqueue_styles' ) );
		add_filter( 'bulk_actions-edit-' . Catches::POST_TYPE, array( Catch_List_Screen::class, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Catches::POST_TYPE, array( Catch_List_Screen::class, 'group_into_session' ), 10, 3 );
		add_action( 'admin_notices', array( Catch_List_Screen::class, 'render_grouped_notice' ) );
		add_filter( 'handle_bulk_actions-edit-' . Catches::POST_TYPE, array( Catch_List_Screen::class, 'publish_ticked' ), 10, 3 );
		add_action( 'admin_notices', array( Catch_List_Screen::class, 'render_published_notice' ) );
		add_filter( 'handle_bulk_actions-edit-' . Catches::POST_TYPE, array( Catch_List_Screen::class, 'set_field' ), 10, 3 );
		add_action( 'admin_notices', array( Catch_List_Screen::class, 'render_set_notice' ) );
		add_filter( 'manage_' . Catches::POST_TYPE . '_posts_columns', array( Catch_List_Screen::class, 'change_columns' ) );
		add_filter( 'default_hidden_columns', array( Catch_List_Screen::class, 'hide_columns' ), 10, 2 );
		add_filter( 'manage_edit-' . Catches::POST_TYPE . '_sortable_columns', array( Catch_List_Screen::class, 'make_caught_sortable' ) );
		add_filter( 'views_edit-' . Catches::POST_TYPE, array( Catch_List_Screen::class, 'add_featured_view' ) );
		add_action( 'restrict_manage_posts', array( Catch_List_Screen::class, 'render_filters' ) );
		add_action( 'pre_get_posts', array( Catch_List_Screen::class, 'filter_and_order' ) );
		add_action( 'manage_' . Catches::POST_TYPE . '_posts_custom_column', array( Catch_List_Screen::class, 'render_column' ), 10, 2 );

		// All Sessions.
		add_action( 'load-edit.php', array( Session_List_Screen::class, 'forget_notices' ) );
		add_action( 'admin_enqueue_scripts', array( Session_List_Screen::class, 'enqueue_styles' ) );
		add_filter( 'bulk_actions-edit-' . Sessions::POST_TYPE, array( Session_List_Screen::class, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Sessions::POST_TYPE, array( Session_List_Screen::class, 'publish_ticked' ), 10, 3 );
		add_action( 'admin_notices', array( Session_List_Screen::class, 'render_published_notice' ) );
		add_filter( 'manage_' . Sessions::POST_TYPE . '_posts_columns', array( Session_List_Screen::class, 'change_columns' ) );
		add_filter( 'manage_edit-' . Sessions::POST_TYPE . '_sortable_columns', array( Session_List_Screen::class, 'make_date_sortable' ) );
		add_action( 'restrict_manage_posts', array( Session_List_Screen::class, 'render_filters' ) );
		add_action( 'pre_get_posts', array( Session_List_Screen::class, 'filter_and_order' ) );
		add_action( 'manage_' . Sessions::POST_TYPE . '_posts_custom_column', array( Session_List_Screen::class, 'render_column' ), 10, 2 );

		// Every image uploaded to the site: what creel needs read, then stripped before it reaches the uploads folder.
		add_action( 'init', array( Media_Pipeline::class, 'register' ) );
		add_filter( 'wp_handle_upload_prefilter', array( Media_Pipeline::class, 'check_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( Media_Pipeline::class, 'check_upload' ) );
		add_filter( 'pre_move_uploaded_file', array( Media_Pipeline::class, 'strip_upload' ), 0, 3 );
		add_filter( 'wp_upload_bits', array( Media_Pipeline::class, 'check_bits' ) );
		add_action( 'add_attachment', array( Media_Pipeline::class, 'record_facts' ) );
		add_filter( 'site_status_tests', array( Media_Pipeline::class, 'add_site_health_tests' ) );

		// Every video creel stores: its web version, made in the background.
		add_action( 'init', array( Web_Versions::class, 'register' ) );
		add_action( Web_Versions::JOB, array( Web_Versions::class, 'make_next' ) );
		add_action( 'delete_attachment', array( Web_Versions::class, 'delete_original' ) );
		add_filter( 'render_block_core/video', array( Web_Versions::class, 'hide_in_block' ), 10, 2 );
		add_filter( 'wp_video_shortcode', array( Web_Versions::class, 'hide_in_shortcode' ), 10, 2 );
		add_filter( 'shortcode_atts_video', array( Videos::class, 'play_in_shortcode' ) );
		add_action( 'attachment_submitbox_misc_actions', array( Video_Screens::class, 'render_video_status' ) );
		add_action( 'admin_post_' . Video_Screens::DOWNLOAD_ORIGINAL, array( Video_Screens::class, 'download_original' ) );
		add_filter( 'heartbeat_received', array( Video_Screens::class, 'heartbeat' ), 10, 2 );
		add_action( 'admin_post_' . Video_Screens::REMAKE, array( Video_Screens::class, 'remake' ) );
		add_action( 'admin_post_' . Video_Screens::DELETE_ORIGINALS, array( Video_Screens::class, 'delete_originals' ) );

		// Video posters: reached through their video, never listed beside it.
		add_filter( 'ajax_query_attachments_args', array( Videos::class, 'hide_posters' ) );
		add_filter( 'rest_attachment_query', array( Videos::class, 'hide_posters' ) );
		add_action( 'pre_get_posts', array( Videos::class, 'hide_posters_from_library_list' ) );
		add_filter( 'posts_where', array( Videos::class, 'leave_out_posters' ), 10, 2 );

		// creel's uploader: files sent in pieces onto their catch.
		add_action( 'rest_api_init', array( Upload_Routes::class, 'register' ) );
		add_action( 'rest_api_init', array( Import_Routes::class, 'register' ) );
		add_action( 'rest_api_init', array( Video_Routes::class, 'register' ) );
		add_action( 'rest_api_init', array( Location_Routes::class, 'register' ) );
		add_action( 'rest_api_init', array( Species_Routes::class, 'register' ) );
		add_action( Uploads::CLEAN_UP, array( Uploads::class, 'clean_up' ) );

		// Photo import: Catches › Import photos, then Catches › Finish catches.
		add_action( 'admin_menu', array( Photo_Import_Screen::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( Photo_Import_Screen::class, 'enqueue_scripts' ) );
		add_action( 'admin_menu', array( Finish_Catches_Screen::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( Finish_Catches_Screen::class, 'enqueue_scripts' ) );

		// The private map: Catches › Private map, every catch at its exact position.
		add_action( 'admin_menu', array( Private_Map_Screen::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( Private_Map_Screen::class, 'enqueue_scripts' ) );

		// Scripts and styles, built from src/.
		add_action( 'init', array( Assets::class, 'register' ) );

		// Mentions: the catches and sessions a post mentions, for their pages' Posts sections.
		add_action( 'init', array( Mentions::class, 'register' ) );
		add_action( 'save_post_' . Mentions::POST_TYPE, array( Mentions::class, 'work_out' ), 10, 2 );

		// Likes: each catch's, session's and post's count, through creel's public likes routes.
		add_action( 'init', array( Likes::class, 'register' ) );
		add_action( 'rest_api_init', array( Like_Routes::class, 'register' ) );

		// Public pages: blocks in the public look, and the layouts and patterns made from them.
		add_action( 'init', array( Look::class, 'register' ) );
		add_action( 'enqueue_block_assets', array( Look::class, 'add_custom_properties' ) );
		add_action( 'init', array( Blocks::class, 'register' ) );
		add_filter( 'block_type_metadata', array( Blocks::class, 'label_settings' ) );
		add_action( 'enqueue_block_editor_assets', array( Map_Html::class, 'enqueue_editor_assets' ) );
		add_action( 'init', array( Layouts::class, 'register' ) );
		add_filter( 'single_template_hierarchy', array( Layouts::class, 'pick_session_layout' ) );
		// A page layout's two columns: each block's place in one column, and one column when a
		// column has nothing to show.
		add_filter( 'render_block_data', array( Page_Columns::class, 'place_blocks' ) );
		add_filter( 'render_block', array( Page_Columns::class, 'mark_place' ), 10, 2 );
		add_filter( 'render_block_core/columns', array( Page_Columns::class, 'mark_one_column' ), 10, 2 );
		add_action( 'init', array( Patterns::class, 'register' ) );
		add_filter( 'display_post_states', array( Journal_Pages::class, 'add_states' ), 10, 2 );
		add_filter( 'the_content', array( Plain_Text::class, 'catch_content' ), 0 );
		// A session's story: its galleries as big photos and strips, every photo opening the photo viewer.
		add_filter( 'post_gallery', array( Story_Html::class, 'gallery' ), 10, 2 );
		add_filter( 'wp_video_shortcode_library', array( Story_Html::class, 'video_player' ) );
		add_filter( 'wp_video_shortcode', array( Story_Html::class, 'prepare_video' ), 15, 2 );

		// Menu icons: an icon the angler picks for each item of the site's menu, in the Site Editor,
		// drawn before its words.
		add_filter( 'register_block_type_args', array( Site_Menu_Icons::class, 'add_settings' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( Site_Menu_Icons::class, 'enqueue_editor_assets' ) );
		foreach ( Site_Menu_Icons::LINK_BLOCKS as $link_block ) {
			add_filter( 'render_block_' . $link_block, array( Site_Menu_Icons::class, 'add_icon' ), 10, 3 );
		}

		// Feeds: fishing sessions and lone catches in the main feed when first published, each with its
		// cover and summary, a session with its catches and a catch with its facts, and videos as their
		// posters.
		add_action( 'pre_get_posts', array( Feeds::class, 'add_records_to_main_feed' ) );
		add_filter( 'posts_clauses', array( Feeds::class, 'place_items' ), 10, 2 );
		add_filter( 'the_posts', array( Feeds::class, 'date_items' ), 10, 2 );
		add_filter( 'the_content_feed', array( Feeds::class, 'session_item' ) );
		add_filter( 'the_content_feed', array( Feeds::class, 'lone_catch_item' ) );
		add_filter( 'the_excerpt_rss', array( Feeds::class, 'session_summary' ) );
		add_filter( 'the_excerpt_rss', array( Feeds::class, 'lone_catch_summary' ) );
		add_filter( 'wp_video_shortcode', array( Feeds::class, 'video_as_poster' ), 20, 2 );

		// Settings › creel.
		add_action( 'admin_menu', array( Settings_Screen::class, 'add_page' ) );
		add_action( 'admin_init', array( Settings_Screen::class, 'register' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Settings::class, 'after_change' ), 10, 2 );
		add_action( 'add_option_' . Settings::OPTION, array( Settings::class, 'after_first_save' ), 10, 2 );

		add_action( 'admin_notices', array( new Admin_Notices( CREEL_DIR ), 'render' ) );

		// Upgrades: a journal's stored data brought up to date after any update, by itself.
		add_action( 'wp_loaded', array( Upgrades::class, 'check' ) );
		add_action( Upgrades::JOB, array( Upgrades::class, 'run_in_background' ) );
		add_action( 'admin_notices', array( Upgrade_Notices::class, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( Upgrade_Notices::class, 'enqueue_script' ) );
		add_filter( 'heartbeat_received', array( Upgrade_Notices::class, 'heartbeat' ), 10, 2 );
		add_action( 'admin_post_' . Upgrade_Notices::TRY_AGAIN, array( Upgrade_Notices::class, 'try_again' ) );
		add_filter( 'site_status_tests', array( Upgrade_Notices::class, 'add_site_health_test' ) );

		// Moving a journal: what creel adds to WordPress's export file, and its fixes after the
		// WordPress Importer has run (Tools › Import or `wp import`).
		add_action( 'export_wp', array( Journal_Export::class, 'start' ) );
		add_action( 'rss2_head', array( Journal_Export::class, 'add_to_file' ) );
		add_action( 'admin_post_' . Journal_Export::ORIGINAL, array( Journal_Export::class, 'send_original' ) );
		add_action( 'admin_post_nopriv_' . Journal_Export::ORIGINAL, array( Journal_Export::class, 'send_original' ) );
		add_action( 'admin_notices', array( Journal_Export::class, 'warn' ) );
		add_action( 'import_start', array( Journal_Import::class, 'start' ) );
		add_filter( 'wp_import_posts', array( Journal_Import::class, 'leave_out_creels_items' ) );
		add_filter( 'wp_import_terms', array( Journal_Import::class, 'note_terms' ) );
		add_filter( 'wp_import_existing_post', array( Journal_Import::class, 'note_existing' ) );
		add_filter( 'wp_import_post_meta', array( Journal_Import::class, 'note_post' ), 10, 3 );
		add_action( 'import_end', array( Journal_Import::class, 'finish' ) );
		add_action( 'admin_notices', array( Settings_Screen::class, 'render_imported_notice' ) );
		add_action( 'admin_post_' . Settings_Screen::CHOOSE, array( Settings_Screen::class, 'choose_imported' ) );

		// Addresses: rebuilt once after any update, since an update doesn't activate creel again.
		add_action( 'wp_loaded', array( Lifecycle::class, 'rebuild_addresses_after_update' ) );

		// Updates: creel's GitHub releases, offered as any plugin's updates are.
		add_filter( 'update_plugins_github.com', array( Updater::class, 'offer' ), 10, 3 );
		add_filter( 'plugins_api', array( Updater::class, 'describe' ), 10, 3 );
		add_action( 'load-update-core.php', array( Updater::class, 'check_again' ), 9 );
	}
}
