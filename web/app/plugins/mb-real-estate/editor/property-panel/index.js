import { Flex } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

import Field from './field';

const POST_TYPE = 'mbre_property';

// Types and limits by meta key, printed by the PropertyPanel PHP class.
const schemas = window.mbrePropertySchemas;

const fields = [
	{ key: 'mbre_price', label: __( 'Price, USD', 'mb-real-estate' ) },
	{
		key: 'mbre_previous_price',
		label: __( 'Previous price, USD', 'mb-real-estate' ),
		help: __( '0 if the price was not reduced.', 'mb-real-estate' ),
	},
	{ key: 'mbre_area', label: __( 'Area, m²', 'mb-real-estate' ) },
	{ key: 'mbre_rooms', label: __( 'Rooms', 'mb-real-estate' ) },
	{
		key: 'mbre_floor',
		label: __( 'Floor', 'mb-real-estate' ),
		help: __( '0 for a house.', 'mb-real-estate' ),
	},
	{
		key: 'mbre_floors_total',
		label: __( 'Floors in the building', 'mb-real-estate' ),
	},
	{ key: 'mbre_address', label: __( 'Address', 'mb-real-estate' ) },
	{ key: 'mbre_latitude', label: __( 'Latitude', 'mb-real-estate' ) },
	{ key: 'mbre_longitude', label: __( 'Longitude', 'mb-real-estate' ) },
	{ key: 'mbre_sold', label: __( 'Sold', 'mb-real-estate' ) },
];

const PropertyFields = ( { postId } ) => {
	const [ meta, setMeta ] = useEntityProp(
		'postType',
		POST_TYPE,
		'meta',
		postId
	);

	if ( ! meta ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="property-fields"
			title={ __( 'Property details', 'mb-real-estate' ) }
		>
			<Flex direction="column" gap={ 4 }>
				{ fields.map( ( { key, label, help } ) => (
					<Field
						key={ key }
						label={ label }
						help={ help }
						schema={ schemas[ key ] }
						value={ meta[ key ] }
						onChange={ ( value ) =>
							setMeta( { ...meta, [ key ]: value } )
						}
					/>
				) ) }
			</Flex>
		</PluginDocumentSettingPanel>
	);
};

const PropertyPanel = () => {
	const { postId, postType } = useSelect( ( select ) => {
		const { getCurrentPostId, getCurrentPostType } = select( editorStore );

		return { postId: getCurrentPostId(), postType: getCurrentPostType() };
	}, [] );

	// The same screen can switch to editing the template of the property.
	return postType === POST_TYPE ? (
		<PropertyFields key={ postId } postId={ postId } />
	) : null;
};

registerPlugin( 'mbre-property-panel', { render: PropertyPanel } );
