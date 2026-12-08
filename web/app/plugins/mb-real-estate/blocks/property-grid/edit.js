import {
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';

const TEMPLATE = [ [ 'mbre/property-card' ] ];

// The same limit as PropertyGridQuery::MAX_COUNT, which the server enforces.
const MAX_COUNT = 24;

// The values are the cases of the GridSort enum.
const SORT_OPTIONS = [
	{ value: 'newest', label: __( 'Newest first', 'mb-real-estate' ) },
	{ value: 'price-asc', label: __( 'Cheapest first', 'mb-real-estate' ) },
	{
		value: 'price-desc',
		label: __( 'Most expensive first', 'mb-real-estate' ),
	},
	{ value: 'area-desc', label: __( 'Largest first', 'mb-real-estate' ) },
];

const EmptyGrid = () => (
	<Placeholder
		icon={ metadata.icon }
		label={ __( 'Property Grid', 'mb-real-estate' ) }
		instructions={ __(
			'There are no published properties to show.',
			'mb-real-estate'
		) }
	/>
);

export default function Edit( { attributes: { count, sort }, setAttributes } ) {
	// Mounted but hidden: the editor saves the card template, the author sees the server preview.
	const templateProps = useInnerBlocksProps(
		{ hidden: true },
		{ template: TEMPLATE, templateLock: 'all' }
	);

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Properties', 'mb-real-estate' ) }>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Number of properties', 'mb-real-estate' ) }
						min={ 1 }
						max={ MAX_COUNT }
						value={ count }
						onChange={ ( value ) =>
							setAttributes( { count: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Sort order', 'mb-real-estate' ) }
						options={ SORT_OPTIONS }
						value={ sort }
						onChange={ ( value ) =>
							setAttributes( { sort: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					attributes={ { count, sort } }
					EmptyResponsePlaceholder={ EmptyGrid }
				/>
			</Disabled>
			<div { ...templateProps } />
		</div>
	);
}
