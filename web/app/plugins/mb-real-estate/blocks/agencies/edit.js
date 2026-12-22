import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import {
	Disabled,
	PanelBody,
	Placeholder,
	RangeControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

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

export default function Edit( { attributes: { count }, setAttributes } ) {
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
				</PanelBody>
			</InspectorControls>
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ { count } }
					EmptyResponsePlaceholder={ NoAgencies }
				/>
			</Disabled>
		</div>
	);
}
