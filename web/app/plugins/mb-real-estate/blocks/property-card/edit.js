import { useBlockProps } from '@wordpress/block-editor';
import { Disabled, Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';

const CardPlaceholder = ( { instructions } ) => (
	<Placeholder
		icon={ metadata.icon }
		label={ __( 'Property Card', 'mb-real-estate' ) }
		instructions={ instructions }
	/>
);

const EmptyCard = () => (
	<CardPlaceholder
		instructions={ __(
			'The card appears when the property is published without a password.',
			'mb-real-estate'
		) }
	/>
);

export default function Edit( { context: { postId, postType } } ) {
	const blockProps = useBlockProps();

	if ( ! postId || postType !== 'mbre_property' ) {
		return (
			<div { ...blockProps }>
				<CardPlaceholder
					instructions={ __(
						'Place this block in a property or in a Query Loop that lists properties.',
						'mb-real-estate'
					) }
				/>
			</div>
		);
	}

	return (
		<div { ...blockProps }>
			<Disabled>
				<ServerSideRender
					block={ metadata.name }
					urlQueryArgs={ { post_id: postId } }
					EmptyResponsePlaceholder={ EmptyCard }
				/>
			</Disabled>
		</div>
	);
}
