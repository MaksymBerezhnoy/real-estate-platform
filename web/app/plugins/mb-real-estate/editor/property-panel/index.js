import { Flex } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { dispatch, useSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

import Field from './field';
import PhotosPanel from './photos-panel';

const POST_TYPE = 'mbre_property';

// Printed by the PropertyPanel PHP class from the MetaKey enum.
const fields = window.mbrePropertyFields ?? [];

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
				{ fields.map( ( { key, ...field } ) => (
					<Field
						key={ key }
						{ ...field }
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

// The first photo of the Photos panel is the featured image: a second control for it would disagree until saved.
dispatch( editorStore ).removeEditorPanel( 'featured-image' );

const PropertyPanel = () => {
	const { postId, postType } = useSelect( ( select ) => {
		const { getCurrentPostId, getCurrentPostType } = select( editorStore );

		return { postId: getCurrentPostId(), postType: getCurrentPostType() };
	}, [] );

	// The same screen can switch to editing the template of the property.
	if ( postType !== POST_TYPE ) {
		return null;
	}

	return (
		<>
			<PropertyFields key={ postId } postId={ postId } />
			<PhotosPanel key={ `photos-${ postId }` } postId={ postId } />
		</>
	);
};

registerPlugin( 'mbre-property-panel', { render: PropertyPanel } );
