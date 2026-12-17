import {
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { Preview, SimilarPreview } from './preview';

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

const HEADING_OPTIONS = [ 2, 3, 4, 5, 6 ].map( ( level ) => ( {
	value: String( level ),
	label: `H${ level }`,
} ) );

export default function Edit( {
	attributes: { count, sort, headingLevel, showFilters, similar },
	context: { postId, postType },
	setAttributes,
} ) {
	// Mounted but hidden: the editor saves the card template, the author sees the server preview.
	const templateProps = useInnerBlocksProps(
		{ hidden: true },
		{ template: TEMPLATE, templateLock: 'all' }
	);

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Properties', 'mb-real-estate' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Similar to the current property',
							'mb-real-estate'
						) }
						help={ __(
							'The newest properties of the same type and district for a close price, with a heading. The filters and the sort order do not apply.',
							'mb-real-estate'
						) }
						checked={ similar }
						onChange={ ( value ) =>
							setAttributes( { similar: value } )
						}
					/>
					{ ! similar && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Show filters', 'mb-real-estate' ) }
							help={ __(
								'Visitors can filter, sort and page through all properties. Use it in one grid per page.',
								'mb-real-estate'
							) }
							checked={ showFilters }
							onChange={ ( value ) =>
								setAttributes( { showFilters: value } )
							}
						/>
					) }
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={
							showFilters && ! similar
								? __( 'Properties per page', 'mb-real-estate' )
								: __( 'Number of properties', 'mb-real-estate' )
						}
						min={ 1 }
						max={ MAX_COUNT }
						value={ count }
						onChange={ (
							// RangeControl passes undefined on reset.
							value = metadata.attributes.count.default
						) => setAttributes( { count: value } ) }
					/>
					{ ! similar && (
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
					) }
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Card heading level', 'mb-real-estate' ) }
						help={
							similar
								? __(
										'The heading of the block is one level higher.',
										'mb-real-estate'
									)
								: __(
										'One level below the heading above the grid.',
										'mb-real-estate'
									)
						}
						options={
							similar
								? HEADING_OPTIONS.slice( 1 )
								: HEADING_OPTIONS
						}
						value={ String(
							// As in render.php: the block prints the heading above the cards itself.
							similar ? Math.max( 3, headingLevel ) : headingLevel
						) }
						onChange={ ( value ) =>
							setAttributes( { headingLevel: Number( value ) } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			{ similar ? (
				<SimilarPreview
					count={ count }
					headingLevel={ headingLevel }
					postId={ postType === 'mbre_property' ? postId : 0 }
				/>
			) : (
				<Preview attributes={ { count, sort, showFilters } } />
			) }
			<div { ...templateProps } />
		</div>
	);
}
