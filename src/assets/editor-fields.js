/**
 * Block-editor controls for the fields a plugin declares with WP_Editor_Field.
 *
 * Each copy of the library enqueues this under its own handle, so the config is keyed by that
 * handle, which WordPress also writes into the script tag's id as `{handle}-js`.
 */
( function ( wp ) {
	'use strict';

	var script = document.currentScript;
	var handle = script ? script.id.replace( /-js$/, '' ) : '';
	var config = ( window.wpSettingsEditorFields || {} )[ handle ];

	if ( ! config || ! config.fields.length ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useSelect = wp.data.useSelect;
	var components = wp.components;
	var strings = config.strings;
	var editorPlugins = wp.editor && wp.editor.PluginPostStatusInfo ? wp.editor : wp.editPost;

	// Core's `error` icon. @wordpress/icons is not a script global, so the path is copied.
	var ERROR_ICON =
		'M12 9L12 14M12 15.5V17M11.1284 5.04947L3.83827 18.0097C3.46331 18.6763 3.94502 19.5 4.70985 19.5H19.2902C20.055 19.5 20.5367 18.6763 20.1617 18.0097L12.8716 5.04947C12.4893 4.36982 11.5107 4.36982 11.1284 5.04947Z';

	function slug( value ) {
		return String( value ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' );
	}

	function fieldId( field, where ) {
		return handle + '-' + slug( field.key ) + '-' + where;
	}

	function isEmpty( field, value ) {
		if ( field.storage === 'taxonomy' ) {
			return ! value || value.length === 0;
		}
		if ( typeof value === 'string' ) {
			value = value.trim();
		}
		return value === undefined || value === null || value === '' || value === false || value === 0 || value === '0';
	}

	/**
	 * The field's value, its terms when a taxonomy, and whether the last publish was refused over it.
	 */
	function useField( field ) {
		return useSelect(
			function ( select ) {
				var editor = select( 'core/editor' );
				var core = select( 'core' );
				var value;

				if ( field.storage === 'taxonomy' ) {
					value = editor.getEditedPostAttribute( field.restBase ) || [];
				} else {
					value = ( editor.getEditedPostAttribute( 'meta' ) || {} )[ field.key ];
				}

				var error = core.getLastEntitySaveError( 'postType', editor.getCurrentPostType(), editor.getCurrentPostId() );
				var refused = !! (
					error &&
					error.code === config.errorCode &&
					error.data &&
					Array.isArray( error.data.fields ) &&
					error.data.fields.indexOf( field.key ) !== -1
				);

				return {
					value: value,
					invalid: refused && isEmpty( field, value ),
					terms:
						field.storage === 'taxonomy'
							? core.getEntityRecords( 'taxonomy', field.key, { per_page: -1, orderby: 'name', order: 'asc', context: 'view' } )
							: null,
					media: field.type === 'media' && value ? core.getMedia( value, { context: 'view' } ) : null,
				};
			},
			[ field.key ]
		);
	}

	function edit( field, value ) {
		var edits = {};

		if ( field.storage === 'taxonomy' ) {
			// Always one element or none, so the stored shape never carries a second term to choose from.
			edits[ field.restBase ] = value === '' || value === null ? [] : [ parseInt( value, 10 ) ];
		} else {
			edits.meta = {};
			edits.meta[ field.key ] = value;
		}

		wp.data.dispatch( 'core/editor' ).editPost( edits );
	}

	function displayValue( field, state ) {
		var value = state.value;

		switch ( field.type ) {
			case 'single_term':
				var chosen = ( state.terms || [] ).find( function ( term ) {
					return value && value.length && term.id === value[ 0 ];
				} );
				return chosen ? chosen.name : '';
			case 'select':
				var option = field.options.find( function ( candidate ) {
					return candidate.value === value;
				} );
				return option ? option.label : '';
			case 'toggle':
				return value ? strings.yes : strings.no;
			case 'media':
				return state.media && state.media.title ? state.media.title.rendered || '' : value ? '#' + value : '';
			default:
				return value === undefined || value === null ? '' : String( value );
		}
	}

	function labelFor( field ) {
		// Appended as core's ControlWithError does.
		return field.required ? field.label + ' (' + strings.required + ')' : field.label;
	}

	function Indicator( props ) {
		return el(
			props.tag || 'p',
			{ id: props.id, className: 'wp-settings-editor-field__indicator is-invalid' },
			el(
				'svg',
				{
					xmlns: 'http://www.w3.org/2000/svg',
					viewBox: '0 0 24 24',
					width: 16,
					height: 16,
					fill: 'none',
					stroke: 'currentColor',
					strokeWidth: 1.5,
					'aria-hidden': true,
					focusable: false,
					className: 'wp-settings-editor-field__indicator-icon',
				},
				el( 'path', { d: ERROR_ICON } )
			),
			props.message
		);
	}

	/**
	 * The field's control. `where` keeps ids unique when the same field renders in two places.
	 */
	function Control( props ) {
		var field = props.field;
		var state = useField( field );
		var messageId = fieldId( field, props.where ) + '-message';
		var a11y = state.invalid ? { 'aria-invalid': true, 'aria-describedby': messageId } : {};
		var common = {
			__nextHasNoMarginBottom: true,
			label: labelFor( field ),
			hideLabelFromVision: !! props.hideLabel,
			help: field.help || undefined,
		};
		var control;

		switch ( field.type ) {
			case 'single_term':
				var termOptions = ( state.terms || [] ).map( function ( term ) {
					return { label: term.name, value: String( term.id ) };
				} );
				var selected = state.value && state.value.length ? String( state.value[ 0 ] ) : '';

				// A radio list in the popover, as core's Status popover has; a dropdown elsewhere, where a
				// popover opened from inside a panel would cover it.
				control =
					props.where === 'popover'
						? el( components.RadioControl, Object.assign( {}, common, a11y, {
								selected: selected,
								options: termOptions,
								onChange: function ( next ) {
									edit( field, next );
								},
						  } ) )
						: el( components.SelectControl, Object.assign( {}, common, a11y, {
								__next40pxDefaultSize: true,
								value: selected,
								options: [ { label: strings.none, value: '' } ].concat( termOptions ),
								onChange: function ( next ) {
									edit( field, next );
								},
						  } ) );
				break;
			case 'select':
				control = el( components.SelectControl, Object.assign( {}, common, a11y, {
					__next40pxDefaultSize: true,
					value: state.value || '',
					options: [ { label: strings.none, value: '' } ].concat( field.options ),
					onChange: function ( next ) {
						edit( field, next );
					},
				} ) );
				break;
			case 'toggle':
				control = el( components.ToggleControl, Object.assign( {}, common, a11y, {
					checked: !! state.value,
					onChange: function ( next ) {
						edit( field, next );
					},
				} ) );
				break;
			case 'number':
				control = el( components.TextControl, Object.assign( {}, common, a11y, {
					__next40pxDefaultSize: true,
					type: 'number',
					value: state.value === undefined || state.value === null ? '' : String( state.value ),
					onChange: function ( next ) {
						edit( field, next === '' ? 0 : parseInt( next, 10 ) || 0 );
					},
				} ) );
				break;
			case 'media':
				control = el( MediaControl, { field: field, state: state, a11y: a11y, hideLabel: props.hideLabel, where: props.where } );
				break;
			default:
				control = el( components.TextControl, Object.assign( {}, common, a11y, {
					__next40pxDefaultSize: true,
					value: state.value || '',
					onChange: function ( next ) {
						edit( field, next );
					},
				} ) );
		}

		return el(
			'div',
			{ className: 'wp-settings-editor-field' + ( state.invalid ? ' is-invalid' : '' ) },
			control,
			state.invalid ? el( Indicator, { id: messageId, message: field.message } ) : null
		);
	}

	function MediaControl( props ) {
		var field = props.field;
		var state = props.state;
		var labelId = fieldId( field, props.where ) + '-label';
		var source = state.media
			? ( state.media.media_details &&
					state.media.media_details.sizes &&
					state.media.media_details.sizes.medium &&
					state.media.media_details.sizes.medium.source_url ) ||
			  state.media.source_url
			: '';

		return el(
			'div',
			{ className: 'wp-settings-editor-field__media', role: 'group', 'aria-labelledby': labelId },
			el(
				'span',
				{ id: labelId, className: props.hideLabel ? 'screen-reader-text' : 'wp-settings-editor-field__label' },
				labelFor( field )
			),
			source ? el( 'img', { src: source, alt: state.media.alt_text || '', className: 'wp-settings-editor-field__media-preview' } ) : null,
			el(
				wp.blockEditor.MediaUploadCheck,
				null,
				el( wp.blockEditor.MediaUpload, {
					allowedTypes: [ 'image' ],
					value: state.value || undefined,
					onSelect: function ( media ) {
						edit( field, media.id );
					},
					render: function ( upload ) {
						return el(
							Fragment,
							null,
							el(
								components.Button,
								Object.assign( {}, props.a11y, { variant: 'secondary', onClick: upload.open } ),
								state.value ? strings.replace : strings.select
							),
							state.value
								? el(
										components.Button,
										{
											variant: 'tertiary',
											isDestructive: true,
											onClick: function () {
												edit( field, 0 );
											},
										},
										strings.remove
								  )
								: null
						);
					},
				} )
			),
			field.help ? el( 'p', { className: 'components-base-control__help' }, field.help ) : null
		);
	}

	function PopoverHeader( props ) {
		// Experimental in core; a release that renames it leaves a plain heading rather than a crash.
		var Header = wp.blockEditor && wp.blockEditor.__experimentalInspectorPopoverHeader;

		return Header
			? el( Header, { title: props.title, onClose: props.onClose } )
			: el( 'h2', { className: 'block-editor-inspector-popover-header__heading' }, props.title );
	}

	// Core's pencil icon, as on its own summary rows.
	var EDIT_ICON = [ 'M5 19.25H12', 'M10 15L7.5 15.5L8 13L16 5L18 7L10 15Z' ];

	/**
	 * Mirrors core's Status row: label, current value and an edit button, the control in a popover.
	 *
	 * The class names are core's DataForm panel row's, so the row reads as one of core's. They carry
	 * only the look; a release that renames them leaves a plain row that still works.
	 */
	function SummaryRow( props ) {
		var field = props.field;
		var state = useField( field );
		var anchorState = wp.element.useState( null );
		var anchor = anchorState[ 0 ];
		var popoverProps = wp.element.useMemo(
			function () {
				// Anchored to the whole row, as core does, so the popover stays put when the value changes.
				return { anchor: anchor, placement: 'left-start', offset: 36, shift: true };
			},
			[ anchor ]
		);
		var shown = displayValue( field, state ) || strings.none;
		var controlId = fieldId( field, 'row' ) + '-value';

		return el(
			'div',
			{
				className: 'dataforms-layouts-panel__field-dropdown-anchor wp-settings-editor-field__row',
				ref: function ( node ) {
					anchorState[ 1 ]( node );
				},
			},
			el( components.Dropdown, {
				contentClassName: 'wp-settings-editor-field__popover',
				popoverProps: popoverProps,
				focusOnMount: true,
				renderToggle: function ( toggle ) {
					return el(
						'div',
						{
							className: 'dataforms-layouts-panel__field-trigger dataforms-layouts-panel__field-trigger--label-side',
							// The button is the keyboard target; the row answers a click anywhere, as core's does.
							onClick: toggle.onToggle,
						},
						el(
							'span',
							{ className: 'dataforms-layouts-panel__field-label dataforms-layouts-panel__field-label--label-position-side' },
							field.label
						),
						el(
							'span',
							{ id: controlId, className: 'dataforms-layouts-panel__field-control' + ( state.invalid ? ' is-invalid' : '' ) },
							state.invalid ? el( Indicator, { message: shown, tag: 'span' } ) : shown
						),
						el( components.Button, {
							className: 'dataforms-layouts-panel__field-trigger-icon',
							size: 'small',
							icon: el(
								'svg',
								{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, 'aria-hidden': true, focusable: false },
								el( 'path', { d: EDIT_ICON[ 0 ] } ),
								el( 'path', { d: EDIT_ICON[ 1 ], fill: 'currentColor' } )
							),
							label: wp.i18n.sprintf( strings.edit, field.label ),
							'aria-expanded': toggle.isOpen,
							'aria-haspopup': 'dialog',
							'aria-describedby': controlId,
							onClick: function ( event ) {
								event.stopPropagation();
								toggle.onToggle();
							},
						} )
					);
				},
				renderContent: function ( content ) {
					return el(
						Fragment,
						null,
						el( PopoverHeader, { title: field.label, onClose: content.onClose } ),
						el( Control, { field: field, where: 'popover', hideLabel: true } )
					);
				},
			} )
		);
	}

	function panels() {
		var groups = [];

		config.fields.forEach( function ( field ) {
			if ( field.placement !== 'panel' ) {
				return;
			}
			var group = groups.find( function ( candidate ) {
				return candidate.title === field.panel;
			} );
			if ( ! group ) {
				group = { title: field.panel, fields: [] };
				groups.push( group );
			}
			group.fields.push( field );
		} );

		return groups;
	}

	function Fields() {
		var postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );
		var refusal = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			var error = select( 'core' ).getLastEntitySaveError( 'postType', editor.getCurrentPostType(), editor.getCurrentPostId() );

			return error && error.code === config.errorCode ? error : null;
		}, [] );

		// Core leaves the refused "publish" as an unsaved edit, so Status would read Published on a
		// post the server kept as it was.
		wp.element.useEffect(
			function () {
				if ( ! refusal ) {
					return;
				}
				var editor = wp.data.select( 'core/editor' );
				var saved = editor.getCurrentPost().status;

				if ( editor.getEditedPostAttribute( 'status' ) !== saved ) {
					wp.data.dispatch( 'core/editor' ).editPost( { status: saved }, { undoIgnore: true } );
				}
			},
			[ refusal ]
		);

		if ( postType !== config.postType ) {
			return null;
		}

		return el(
			Fragment,
			null,
			config.fields
				.filter( function ( field ) {
					return field.placement === 'summary';
				} )
				.map( function ( field ) {
					return el(
						editorPlugins.PluginPostStatusInfo,
						{ key: 'row-' + field.key, className: 'wp-settings-editor-field-row' },
						el( SummaryRow, { field: field } )
					);
				} ),
			panels().map( function ( group ) {
				return el(
					editorPlugins.PluginDocumentSettingPanel,
					{ key: 'panel-' + group.title, name: handle + '-' + slug( group.title ), title: group.title },
					group.fields.map( function ( field ) {
						return el( Control, { key: field.key, field: field, where: 'panel' } );
					} )
				);
			} ),
			// Where a refused publish leaves the author; core's notices cannot hold a control.
			config.fields
				.filter( function ( field ) {
					return field.required;
				} )
				.map( function ( field ) {
					return el(
						editorPlugins.PluginPrePublishPanel,
						{ key: 'prepublish-' + field.key, title: field.label, initialOpen: true, className: 'wp-settings-editor-field-prepublish' },
						el( Control, { field: field, where: 'prepublish', hideLabel: true } )
					);
				} )
		);
	}

	function removeTermPanels() {
		var names = config.fields
			.filter( function ( field ) {
				return field.type === 'single_term';
			} )
			.map( function ( field ) {
				return 'taxonomy-panel-' + field.key;
			} );

		if ( ! names.length ) {
			return;
		}

		// Removing them before the post type is known would hide them on every post type.
		var unsubscribe = wp.data.subscribe( function () {
			var editor = wp.data.select( 'core/editor' );

			if ( ! editor || editor.getCurrentPostType() !== config.postType ) {
				return;
			}

			var store = editor.isEditorPanelRemoved ? 'core/editor' : 'core/edit-post';

			names.forEach( function ( name ) {
				if ( ! wp.data.select( store ).isEditorPanelRemoved( name ) ) {
					wp.data.dispatch( store ).removeEditorPanel( name );
				}
			} );
			unsubscribe();
		} );
	}

	wp.domReady( function () {
		removeTermPanels();

		// No icon: core's own panels carry none, and the default plug would mark these out.
		wp.plugins.registerPlugin( handle, {
			render: Fields,
			icon: function () {
				return null;
			},
		} );
	} );
} )( window.wp );
