import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import {
	Disabled,
	PanelBody,
	Placeholder,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

import { HEADING_OPTIONS } from '../../editor/heading-options';
import Field from '../../editor/property-panel/field';
import { usePreviewQueryArgs } from '../../editor/server-preview/use-preview-query-args';
import metadata from './block.json';

// The range of the price meta, MetaKey::Price, which the server enforces.
const PRICE_SCHEMA = { type: 'integer', minimum: 0, maximum: 1000000000 };

const EmptyCalculator = () => (
	<Placeholder
		icon={ metadata.icon }
		label={ getBlockType( metadata.name ).title }
		instructions={ __(
			'The calculator appears when the property is published without a password, has a price and is not sold.',
			'mb-real-estate'
		) }
	/>
);

export default function Edit( {
	attributes: { price, headingLevel, showTitle },
	setAttributes,
	context,
} ) {
	const isProperty = context.postType === 'mbre_property';
	const urlQueryArgs = usePreviewQueryArgs( context );

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'mb-real-estate' ) }>
					{ ! isProperty && (
						<Field
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							schema={ PRICE_SCHEMA }
							label={ __( 'Initial price, $', 'mb-real-estate' ) }
							help={ __(
								'Visitors can change it. On a property page the calculator uses the price of the property.',
								'mb-real-estate'
							) }
							value={ price }
							onChange={ ( value ) =>
								setAttributes( { price: value } )
							}
						/>
					) }
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Heading level', 'mb-real-estate' ) }
						help={ __(
							'One level below the heading of the section with the calculator.',
							'mb-real-estate'
						) }
						options={ HEADING_OPTIONS }
						value={ String( headingLevel ) }
						onChange={ ( value ) =>
							setAttributes( { headingLevel: Number( value ) } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show the title', 'mb-real-estate' ) }
						help={ __(
							'Turn it off under a heading that says the same. Screen readers still read the title.',
							'mb-real-estate'
						) }
						checked={ showTitle }
						onChange={ ( value ) =>
							setAttributes( { showTitle: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ { price, headingLevel, showTitle } }
					// A template being edited has no property: the preview then shows the price field.
					urlQueryArgs={ urlQueryArgs }
					EmptyResponsePlaceholder={ EmptyCalculator }
				/>
			</Disabled>
		</div>
	);
}
