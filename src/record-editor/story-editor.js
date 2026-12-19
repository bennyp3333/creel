/**
 * A fishing session's story editor: WordPress's classic editor (TinyMCE, with its Visual and Text
 * tabs and Add Media), set up through wp.editor as the classic edit screen sets it up, so the story
 * stays HTML with placed photos and [gallery]s, its paragraphs as blank lines. Add Media opens
 * WordPress's media window for the session, which lists its files first (Story_Media_Window).
 *
 * WordPress's editor draws itself around a text area of its own, so React only gives it a place.
 *
 * License: GPL-2.0-or-later
 */
import { useEffect, useImperativeHandle, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * TinyMCE as the classic edit screen has it: paragraphs kept as blank lines (wpautop), its two
 * rows of formatting, and WordPress's own plugins, galleries drawn in place among them (wpview).
 */
const TINYMCE = {
	wpautop: true,
	indent: false,
	plugins:
		'charmap,colorpicker,hr,lists,media,paste,tabfocus,textcolor,wordpress,wpautoresize,wpeditimage,wpemoji,wpgallery,wplink,wpdialogs,wptextpattern,wpview',
	toolbar1:
		'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,wp_adv',
	toolbar2:
		'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help',
	wp_autoresize_on: false,
	resize: 'vertical',
	branding: false,
};

/**
 * The Text tab's buttons, as the classic edit screen has them.
 */
const QUICKTAGS = {
	buttons: 'strong,em,link,block,del,ins,img,ul,ol,li,code,close',
};

/**
 * The editor.
 *
 * @param {Object}                  props
 * @param {string}                  props.id        The text area's ID, which WordPress's editor goes by.
 * @param {string}                  props.initial   The story as it was read.
 * @param {number}                  props.height    How tall the writing area is, in pixels.
 * @param {(story: string) => void} props.onChange  Takes the story as the angler changes it.
 * @param {Object}                  props.editorRef Takes read(), which gives the story as it is now.
 * @return {Element} The editor's place.
 */
export function StoryEditor( { id, initial, height, onChange, editorRef } ) {
	const place = useRef();
	const told = useRef( onChange );
	told.current = onChange;

	/**
	 * The story as it is now, in whichever tab is shown.
	 *
	 * @return {string|undefined} The story, or undefined before the editor is drawn.
	 */
	const read = () =>
		window.wp?.editor?.getContent?.( id ) ??
		document.getElementById( id )?.value;
	useImperativeHandle( editorRef, () => ( { read } ) );

	useEffect( () => {
		const textarea = document.createElement( 'textarea' );
		textarea.id = id;
		textarea.className = 'wp-editor-area';
		textarea.rows = 20;
		textarea.value = initial;
		textarea.setAttribute( 'aria-label', __( 'Story', 'creel' ) );
		place.current.append( textarea );

		// Only what the angler does counts as a change: WordPress's editor tidies the story as it
		// loads it, so the tidied story is the one changes are told from.
		let last = initial;
		const heard = () => {
			const story = read();
			if ( undefined !== story && story !== last ) {
				last = story;
				told.current( story );
			}
		};
		textarea.addEventListener( 'input', heard );

		let drawn = false;
		const draw = () => {
			if ( drawn || ! window.wp?.editor?.initialize ) {
				return;
			}
			drawn = true;
			window.wp.editor.initialize( id, {
				tinymce: {
					...TINYMCE,
					height,
					setup: ( editor ) => {
						editor.on( 'init', () => {
							last = read() ?? last;
						} );
						editor.on(
							'input keyup change undo redo ExecCommand paste',
							heard
						);
					},
				},
				quicktags: QUICKTAGS,
				mediaButtons: true,
			} );
		};
		// The editor's settings and TinyMCE are printed at the page's foot.
		if ( window.wp?.editor?.getDefaultSettings ) {
			draw();
		} else {
			document.addEventListener( 'DOMContentLoaded', draw, {
				once: true,
			} );
		}

		return () => {
			document.removeEventListener( 'DOMContentLoaded', draw );
			textarea.removeEventListener( 'input', heard );
			if ( drawn ) {
				window.wp.editor.remove( id );
			}
			textarea.remove();
		};
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps -- Drawn once: WordPress's editor keeps the story from then on.

	return <div ref={ place } className="creel-session-story" />;
}
