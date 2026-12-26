import { InnerBlocks } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';
import './style.scss';

registerBlockType( metadata.name, {
	edit: Edit,
	// The photo is printed by render.php, the post keeps only the texts over it.
	save: () => <InnerBlocks.Content />,
} );
