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
