import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { getBlockVariations } from '@wordpress/blocks';
import {
	Disabled,
	PanelBody,
	Placeholder,
	TextControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

import { usePreviewQueryArgs } from '../../editor/server-preview/use-preview-query-args';
import metadata from './block.json';

const SummaryPlaceholder = ( { attributes: { part }, instructions } ) => {
	const { title, icon, description } = getBlockVariations(
		metadata.name
	).find( ( { name } ) => name === part );

	return (
		<Placeholder
			icon={ icon }
			label={ title }
			instructions={ instructions ?? description }
		/>
	);
};

// ServerSideRender passes its own props on, the attributes included.
const EmptySummary = ( { attributes } ) => (
	<SummaryPlaceholder
		attributes={ attributes }
		instructions={ __(
			'Nothing to show: the property has no such data, is not published or has a password.',
			'mb-real-estate'
		) }
	/>
);

export default function Edit( {
	attributes: { part, calculatorAnchor },
	setAttributes,
	context,
} ) {
	const { postId, postType } = context;
	const urlQueryArgs = usePreviewQueryArgs( context );

	return (
		<div { ...useBlockProps() }>
			{ /* The editor itself shows the choice of the part: every variation has the "transform" scope. */ }
			{ part === 'price' && (
				<InspectorControls>
					<PanelBody title={ __( 'Settings', 'mb-real-estate' ) }>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Calculator anchor',
								'mb-real-estate'
							) }
							help={ __(
								'HTML anchor of the mortgage calculator on the same page. The monthly payment links to it.',
								'mb-real-estate'
							) }
							value={ calculatorAnchor }
							onChange={ ( value ) =>
								setAttributes( { calculatorAnchor: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>
			) }
			{ postId && postType === 'mbre_property' ? (
				<Disabled>
					<ServerSideRender
						block={ metadata.name }
						attributes={ { part, calculatorAnchor } }
						urlQueryArgs={ urlQueryArgs }
						EmptyResponsePlaceholder={ EmptySummary }
					/>
				</Disabled>
			) : (
				<SummaryPlaceholder attributes={ { part } } />
			) }
		</div>
	);
}
