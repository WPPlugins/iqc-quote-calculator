/**
 * Editor side of the Quote Calculator block.
 *
 * Written against the wp.* globals with no build step, so what is shipped is
 * what is read. The block is dynamic: PHP renders it, and save() returns null.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var Placeholder = wp.components.Placeholder;
	var SelectControl = wp.components.SelectControl;
	var Button = wp.components.Button;
	var Spinner = wp.components.Spinner;
	var PanelBody = wp.components.PanelBody;
	var ExternalLink = wp.components.ExternalLink;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;

	var config = window.iqcquoteBlock || {};

	// One request is shared by every Quote Calculator block in the post.
	var pending = null;

	function loadCalculators( refresh ) {
		if ( refresh || ! pending ) {
			pending = wp
				.apiFetch( {
					path: '/iqc-quote-calculator/v1/calculators' + ( refresh ? '?refresh=1' : '' )
				} )
				.then( function ( response ) {
					return response && response.status ? response : { status: 'unreachable', message: '', calculators: [] };
				} )
				.catch( function ( error ) {
					return {
						status: 'unreachable',
						message: error && error.message ? error.message : '',
						calculators: []
					};
				} );
		}

		return pending;
	}

	function find( list, id ) {
		var i;

		for ( i = 0; i < list.length; i++ ) {
			if ( list[ i ].id === id ) {
				return list[ i ];
			}
		}

		return null;
	}

	function problemText( data ) {
		if ( data.status === 'not_connected' ) {
			return __( 'This site is not connected to InstantQuoteCalculator.com yet.', 'iqc-quote-calculator' );
		}

		if ( data.message ) {
			return data.message;
		}

		if ( data.status === 'key_refused' ) {
			return __( 'InstantQuoteCalculator.com did not accept the API key.', 'iqc-quote-calculator' );
		}

		return __( 'InstantQuoteCalculator.com could not be reached. Please try again in a moment.', 'iqc-quote-calculator' );
	}

	function Edit( props ) {
		var id = props.attributes.calculatorId || '';
		var state = useState( null );
		var data = state[ 0 ];
		var setData = state[ 1 ];
		var blockProps = useBlockProps();
		var all = data && data.calculators ? data.calculators : [];
		var published = all.filter( function ( calculator ) {
			return calculator.published;
		} );
		var chosen = id ? find( all, id ) : null;
		var needsKey = data && ( data.status === 'not_connected' || data.status === 'key_refused' );
		var options;
		var chooser = null;
		var body;

		function reload( refresh ) {
			setData( null );
			loadCalculators( refresh ).then( setData );
		}

		useEffect( function () {
			var mounted = true;

			loadCalculators( false ).then( function ( response ) {
				if ( mounted ) {
					setData( response );
				}
			} );

			return function () {
				mounted = false;
			};
		}, [] );

		function refreshButton( label ) {
			return el(
				Button,
				{
					variant: 'secondary',
					onClick: function () {
						reload( true );
					}
				},
				label
			);
		}

		if ( data && data.status === 'ok' && ( published.length || id ) ) {
			options = [ { value: '', label: __( 'Choose a calculator…', 'iqc-quote-calculator' ) } ].concat(
				published.map( function ( calculator ) {
					return { value: calculator.id, label: calculator.name };
				} )
			);

			// Keep the saved choice visible even when it can no longer be picked.
			if ( id && ! ( chosen && chosen.published ) ) {
				options.push( {
					value: id,
					label: chosen
						? sprintf(
							/* translators: %s: calculator name. */
							__( '%s (draft)', 'iqc-quote-calculator' ),
							chosen.name
						)
						: sprintf(
							/* translators: %s: calculator ID. */
							__( 'Unknown calculator (%s)', 'iqc-quote-calculator' ),
							id
						)
				} );
			}

			chooser = function ( hideLabel ) {
				return el( SelectControl, {
					label: __( 'Calculator', 'iqc-quote-calculator' ),
					hideLabelFromVision: hideLabel,
					value: id,
					options: options,
					onChange: function ( value ) {
						props.setAttributes( { calculatorId: value } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true
				} );
			};
		}

		if ( ! data ) {
			body = el( Spinner );
		} else if ( data.status !== 'ok' ) {
			body = el(
				Fragment,
				null,
				el( 'p', null, problemText( data ) ),
				id
					? el( 'p', null, __( 'The calculator already chosen for this block is still shown on your site.', 'iqc-quote-calculator' ) )
					: null,
				needsKey && ! config.settingsUrl
					? el( 'p', null, __( 'Please ask a site administrator to connect it.', 'iqc-quote-calculator' ) )
					: null,
				el(
					'div',
					{ style: { display: 'flex', gap: '8px', flexWrap: 'wrap' } },
					needsKey && config.settingsUrl
						? el( Button, { variant: 'primary', href: config.settingsUrl }, __( 'Open the settings', 'iqc-quote-calculator' ) )
						: null,
					refreshButton( __( 'Try again', 'iqc-quote-calculator' ) )
				)
			);
		} else if ( ! id && ! published.length ) {
			body = el(
				Fragment,
				null,
				el(
					'p',
					null,
					all.length
						? __( 'Your calculators are all drafts. Publish one and it will appear here.', 'iqc-quote-calculator' )
						: __( 'You have not built a calculator yet.', 'iqc-quote-calculator' )
				),
				el(
					'p',
					null,
					el(
						ExternalLink,
						{ href: config.buildUrl },
						all.length
							? __( 'Open your calculators', 'iqc-quote-calculator' )
							: __( 'Build a calculator', 'iqc-quote-calculator' )
					)
				),
				refreshButton( __( 'Refresh the list', 'iqc-quote-calculator' ) )
			);
		} else if ( ! id ) {
			body = el(
				Fragment,
				null,
				el( 'p', null, __( 'Choose the calculator to show here.', 'iqc-quote-calculator' ) ),
				chooser( true )
			);
		} else {
			body = el(
				Fragment,
				null,
				el(
					'p',
					{ style: { fontSize: '16px', fontWeight: 600, margin: '0 0 4px' } },
					chosen ? chosen.name : id
				),
				el(
					'p',
					null,
					chosen && chosen.published
						? __( 'Visitors see this calculator here. It is not drawn in the editor; preview the page to try it.', 'iqc-quote-calculator' )
						: chosen
							? __( 'This calculator is a draft, so visitors see nothing here until you publish it.', 'iqc-quote-calculator' )
							: __( 'This calculator is not in the connected account. It may have been deleted. Choose another one in the block settings.', 'iqc-quote-calculator' )
				),
				chosen && chosen.editUrl
					? el(
						'p',
						null,
						el( ExternalLink, { href: chosen.editUrl }, __( 'Edit this calculator', 'iqc-quote-calculator' ) )
					)
					: null
			);
		}

		return el(
			'div',
			blockProps,
			chooser
				? el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Calculator', 'iqc-quote-calculator' ), initialOpen: true },
						chooser( true ),
						el(
							'p',
							{ style: { marginTop: '12px' } },
							el(
								Button,
								{
									variant: 'link',
									onClick: function () {
										reload( true );
									}
								},
								__( 'Refresh the list', 'iqc-quote-calculator' )
							)
						)
					)
				)
				: null,
			el(
				Placeholder,
				{
					icon: 'calculator',
					label: __( 'Quote Calculator', 'iqc-quote-calculator' )
				},
				// The placeholder lays its children out in a row; one full-width child stacks them instead.
				el( 'div', { style: { width: '100%' } }, body )
			)
		);
	}

	wp.blocks.registerBlockType( 'iqc-quote-calculator/calculator', {
		// Repeated from block.json because WordPress 6.0 does not hand every block.json field to the editor.
		apiVersion: 3,
		title: __( 'Quote Calculator', 'iqc-quote-calculator' ),
		description: __( 'Show one of your InstantQuoteCalculator.com calculators.', 'iqc-quote-calculator' ),
		category: 'widgets',
		icon: 'calculator',
		attributes: {
			calculatorId: { type: 'string', 'default': '' }
		},
		supports: {
			html: false,
			align: [ 'wide', 'full' ]
		},
		edit: Edit,
		save: function () {
			return null;
		}
	} );
} )( window.wp );
