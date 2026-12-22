import { useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { Disabled, Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

import { usePreviewQueryArgs } from '../../editor/server-preview/use-preview-query-args';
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

export default function Edit( { context } ) {
	const { postId, postType } = context;
	const urlQueryArgs = usePreviewQueryArgs( context );

	return (
		<div { ...useBlockProps() }>
			{ postId && postType === 'mbre_property' ? (
				<Disabled>
					<ServerSideRender
						block={ metadata.name }
						urlQueryArgs={ urlQueryArgs }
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
