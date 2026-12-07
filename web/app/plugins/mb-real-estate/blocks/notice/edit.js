import {
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import Icon from './icon';

/**
 * Block in the editor: the settings sidebar and the editable text.
 *
 * @param {Object}                       props               Block props.
 * @param {Object}                       props.attributes    Current attribute values.
 * @param {(attributes: Object) => void} props.setAttributes Updates attribute values.
 */
export default function Edit( { attributes, setAttributes } ) {
	const { content, tone, showIcon } = attributes;
	const blockProps = useBlockProps( { className: `is-tone-${ tone }` } );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'mb-real-estate' ) }>
					<SelectControl
						label={ __( 'Tone', 'mb-real-estate' ) }
						value={ tone }
						options={ [
							{
								label: __( 'Info', 'mb-real-estate' ),
								value: 'info',
							},
							{
								label: __( 'Success', 'mb-real-estate' ),
								value: 'success',
							},
							{
								label: __( 'Warning', 'mb-real-estate' ),
								value: 'warning',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { tone: value } )
						}
					/>
					<ToggleControl
						label={ __( 'Show icon', 'mb-real-estate' ) }
						checked={ showIcon }
						onChange={ ( value ) =>
							setAttributes( { showIcon: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				{ showIcon && <Icon /> }
				<RichText
					tagName="p"
					className="wp-block-mbre-notice__content"
					value={ content }
					onChange={ ( value ) =>
						setAttributes( { content: value } )
					}
					placeholder={ __( 'Write a notice…', 'mb-real-estate' ) }
				/>
			</div>
		</>
	);
}
