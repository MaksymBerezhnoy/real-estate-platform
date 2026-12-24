import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import {
	Disabled,
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

import { HEADING_OPTIONS } from '../../editor/heading-options';
import metadata from './block.json';

// Printed by MB\RealEstate\Editor\BlockSettings before this script.
const { maxCount } = window.mbreAgenciesSettings ?? {};

const NoAgencies = () => (
	<Placeholder
		icon={ metadata.icon }
		label={ getBlockType( metadata.name ).title }
		instructions={ __(
			'The agencies appear when they have published properties.',
			'mb-real-estate'
		) }
	/>
);

export default function Edit( {
	attributes: { count, headingLevel },
	setAttributes,
} ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'mb-real-estate' ) }>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Number of agencies', 'mb-real-estate' ) }
						min={ 1 }
						max={ maxCount }
						value={ count }
						onChange={ (
							// RangeControl passes undefined on reset.
							value = metadata.attributes.count.default
						) => setAttributes( { count: value } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Heading level', 'mb-real-estate' ) }
						help={ __(
							'One level below the heading above the agencies.',
							'mb-real-estate'
						) }
						options={ HEADING_OPTIONS }
						value={ String( headingLevel ) }
						onChange={ ( value ) =>
							setAttributes( { headingLevel: Number( value ) } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ { count, headingLevel } }
					EmptyResponsePlaceholder={ NoAgencies }
				/>
			</Disabled>
		</div>
	);
}
