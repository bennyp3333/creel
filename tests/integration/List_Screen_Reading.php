<?php
/**
 * List_Screen_Reading: reading wp-admin's lists of records, such as All Catches.
 *
 * @package Creel
 * @license GPL-2.0-or-later
 */

/**
 * What a list test reads in a list wp-admin/edit.php draws: its views, filters, columns, rows,
 * cells, row actions and bulk actions. For tests on Journal_Test_Case.
 */
trait List_Screen_Reading {

	/**
	 * The views above the list.
	 *
	 * @param string $html The list, as catch_list() or session_list() gives it.
	 * @return array<string, bool> Whether each is the view shown, by how it reads, in order.
	 */
	protected function views( string $html ): array {
		$views = array();
		foreach ( $this->xpath( $html )->query( '//ul[' . $this->has_class( 'subsubsub' ) . ']/li/a' ) as $link ) {
			$views[ $this->text_of( $link ) ] = 'page' === $link->getAttribute( 'aria-current' );
		}

		return $views;
	}

	/**
	 * The filters above the list.
	 *
	 * @param string $html   The list, as catch_list() or session_list() gives it.
	 * @param bool   $picked Whether to give each filter's picked value, rather than its choices.
	 * @return array<string, array<string, string>|string> Each filter's choices (labels by value) or
	 *                                                     picked value, by its field's name.
	 */
	protected function filters( string $html, bool $picked = false ): array {
		$filters = array();
		foreach ( $this->xpath( $html )->query( '//div[' . $this->has_class( 'tablenav' ) . ' and ' . $this->has_class( 'top' ) . ']//div[' . $this->has_class( 'actions' ) . ' and not(' . $this->has_class( 'bulkactions' ) . ')]//select' ) as $select ) {
			$choices = array();
			$value   = '';
			foreach ( $this->find( $select, './/option' ) as $option ) {
				$choices[ $option->getAttribute( 'value' ) ] = $this->text_of( $option );
				if ( $option->hasAttribute( 'selected' ) ) {
					$value = $option->getAttribute( 'value' );
				}
			}
			$filters[ $select->getAttribute( 'name' ) ] = $picked ? $value : $choices;
		}

		return $filters;
	}

	/**
	 * A column's heading.
	 *
	 * @param string $html   The list, as catch_list() or session_list() gives it.
	 * @param string $column The column's name, such as creel_caught.
	 */
	protected function heading( string $html, string $column ): DOMElement {
		$heading = $this->xpath( $html )->query( '//table/thead/tr/th[@id="' . $column . '"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $heading, "The list should have a {$column} column." );

		return $heading;
	}

	/**
	 * A list's columns, as their headings read.
	 *
	 * @param string $html The list, as catch_list() or session_list() gives it.
	 * @return array<string, bool> Whether each column shows, by its heading, in order.
	 */
	protected function columns( string $html ): array {
		$columns = array();
		foreach ( $this->xpath( $html )->query( '//table/thead/tr/th[not(' . $this->has_class( 'check-column' ) . ')]' ) as $heading ) {
			// A sortable heading's link holds its name, then how it sorts for screen readers.
			$name                               = $this->find( $heading, './a/span[1]' )[0] ?? $heading;
			$columns[ $this->text_of( $name ) ] = ! in_array( 'hidden', $this->classes( $heading ), true );
		}

		return $columns;
	}

	/**
	 * A row's cell in a column.
	 *
	 * @param DOMElement $row    The row.
	 * @param string     $column The column's name, such as creel_caught.
	 */
	protected function cell( DOMElement $row, string $column ): DOMElement {
		$cell = $this->find( $row, './td[' . $this->has_class( 'column-' . $column ) . ']' )[0] ?? null;
		$this->assertInstanceOf( DOMElement::class, $cell, "The row should have a {$column} cell." );

		return $cell;
	}

	/**
	 * A list's rows.
	 *
	 * @param string $html The list, as catch_list() or session_list() gives it.
	 * @return array<int, DOMElement> Each record's row, by its ID.
	 */
	protected function rows( string $html ): array {
		$rows = array();
		foreach ( $this->xpath( $html )->query( '//tbody[@id="the-list"]/tr[starts-with(@id, "post-")]' ) as $row ) {
			$rows[ (int) substr( $row->getAttribute( 'id' ), strlen( 'post-' ) ) ] = $row;
		}

		return $rows;
	}

	/**
	 * A row's actions under its title, as they read.
	 *
	 * @param DOMElement $row The row.
	 * @return string[] The actions.
	 */
	protected function row_actions( DOMElement $row ): array {
		return array_map(
			fn( DOMElement $action ): string => trim( $this->text_of( $action, false ), ' |' ),
			$this->find( $row, './/div[' . $this->has_class( 'row-actions' ) . ']/span' )
		);
	}

	/**
	 * The bulk actions the list offers, each group's flattened in.
	 *
	 * @param string $html The list, as catch_list() or session_list() gives it.
	 * @return array<string, string> Their names, by value.
	 */
	protected function bulk_actions( string $html ): array {
		$offered = array();
		foreach ( $this->xpath( $html )->query( '//select[@id="bulk-action-selector-top"]//option' ) as $option ) {
			$offered[ $option->getAttribute( 'value' ) ] = trim( $option->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		}

		return $offered;
	}

	/**
	 * The list's bulk actions as the menu shows them: each action, and each group by its name.
	 *
	 * @param string $html The list, as catch_list() or session_list() gives it.
	 * @return string[] Their names, in order.
	 */
	protected function top_level_actions( string $html ): array {
		return array_map(
			fn( DOMElement $entry ): string => 'optgroup' === $entry->tagName ? $entry->getAttribute( 'label' ) : $this->text_of( $entry ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
			iterator_to_array( $this->xpath( $html )->query( '//select[@id="bulk-action-selector-top"]/*' ) )
		);
	}

	/**
	 * The links in some HTML, each text with where it goes.
	 *
	 * @param string $html The HTML, such as the list's notices.
	 * @return array<string, string>
	 */
	protected function links( string $html ): array {
		$links = array();
		foreach ( $this->xpath( $html )->query( '//a' ) as $link ) {
			$links[ $link->textContent ] = $link->getAttribute( 'href' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own.
		}

		return $links;
	}

	/**
	 * Sends a list's Bulk Edit form as the signed-in user, as wp-admin/edit.php takes it.
	 *
	 * @param string                $post_type The list's post type.
	 * @param int[]                 $post_ids  The records ticked.
	 * @param array<string, string> $picked    What's picked in the form, such as _status.
	 * @return string Why WordPress refused, or '' once it saved the records.
	 */
	protected function bulk_edit( string $post_type, array $post_ids, array $picked ): string {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'edit-' . $post_type );
		$_GET     = $picked + array(
			'post_type' => $post_type,
			'action'    => 'edit',
			'bulk_edit' => 'Update',
			'post'      => array_map( 'strval', $post_ids ),
		);
		$_REQUEST = $_GET;
		try {
			do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook.
			bulk_edit_posts( $_REQUEST );

			return '';
		} catch ( WPDieException $refused ) {
			return $refused->getMessage();
		} finally {
			$_GET     = array();
			$_REQUEST = array();
		}
	}

	/**
	 * An XPath over the list's HTML.
	 *
	 * @param string $html The list, as catch_list() or session_list() gives it.
	 */
	protected function xpath( string $html ): DOMXPath {
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );

		return new DOMXPath( $document );
	}
}
