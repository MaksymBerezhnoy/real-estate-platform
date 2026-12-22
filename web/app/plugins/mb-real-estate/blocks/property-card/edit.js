import {
	store as blockEditorStore,
	useBlockEditingMode,
	useBlockProps,
} from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { Disabled, Placeholder } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

import { usePreviewQueryArgs } from '../../editor/server-preview/use-preview-query-args';
import metadata from './block.json';

const CardPlaceholder = ( { instructions } ) => (
	<Placeholder
		icon={ metadata.icon }
		label={ getBlockType( metadata.name ).title }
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

export default function Edit( { clientId, context } ) {
	const { postId, postType } = context;
	const blockProps = useBlockProps();
	const urlQueryArgs = usePreviewQueryArgs( context );

	// The grid previews all its cards itself and keeps this block only as a hidden template.
	const isGridTemplate = useSelect(
		( select ) =>
			select( blockEditorStore ).getBlockParentsByBlockName(
				clientId,
				'mbre/property-grid'
			).length > 0,
		[ clientId ]
	);

	// Disabled blocks cannot be selected and are left out of the List View.
	useBlockEditingMode( isGridTemplate ? 'disabled' : undefined );

	if ( isGridTemplate ) {
		return <div { ...blockProps } />;
	}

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
					urlQueryArgs={ urlQueryArgs }
					EmptyResponsePlaceholder={ EmptyCard }
				/>
			</Disabled>
		</div>
	);
}
