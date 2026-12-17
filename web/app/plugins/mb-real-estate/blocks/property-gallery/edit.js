import { useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { Disabled, Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';

const GalleryPlaceholder = ( { instructions } ) => (
	<Placeholder
		icon={ metadata.icon }
		label={ getBlockType( metadata.name ).title }
		instructions={ instructions }
	/>
);

const EmptyGallery = () => (
	<GalleryPlaceholder
		instructions={ __(
			'The photos appear when the property is published without a password.',
			'mb-real-estate'
		) }
	/>
);

export default function Edit( { context: { postId, postType } } ) {
	return (
		<div { ...useBlockProps() }>
			{ postId && postType === 'mbre_property' ? (
				<Disabled>
					<ServerSideRender
						block={ metadata.name }
						urlQueryArgs={ { post_id: postId } }
						EmptyResponsePlaceholder={ EmptyGallery }
					/>
				</Disabled>
			) : (
				<GalleryPlaceholder
					instructions={ __(
						'The photos of the property appear here.',
						'mb-real-estate'
					) }
				/>
			) }
		</div>
	);
}
