import { useBlockProps } from '@wordpress/block-editor';
import { getBlockType } from '@wordpress/blocks';
import { Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';

// The map itself is drawn by view.js, which the editor does not load.
export default function Edit() {
	return (
		<div { ...useBlockProps() }>
			<Placeholder
				icon={ metadata.icon }
				label={ getBlockType( metadata.name ).title }
				instructions={ __(
					'Visitors see a map of Kyiv here, with the list of properties beside it.',
					'mb-real-estate'
				) }
			/>
		</div>
	);
}
