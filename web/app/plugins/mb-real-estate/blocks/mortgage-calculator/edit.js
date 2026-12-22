import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { Disabled, PanelBody, Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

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
	attributes: { price },
	setAttributes,
	context,
} ) {
	const isProperty = context.postType === 'mbre_property';
	const urlQueryArgs = usePreviewQueryArgs( context );

	return (
		<div { ...useBlockProps() }>
			{ ! isProperty && (
				<InspectorControls>
					<PanelBody title={ __( 'Settings', 'mb-real-estate' ) }>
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
					</PanelBody>
				</InspectorControls>
			) }
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ { price } }
					// A template being edited has no property: the preview then shows the price field.
					urlQueryArgs={ urlQueryArgs }
					EmptyResponsePlaceholder={ EmptyCalculator }
				/>
			</Disabled>
		</div>
	);
}
