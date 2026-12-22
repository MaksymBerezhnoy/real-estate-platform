import { InnerBlocks } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';
import './style.scss';

registerBlockType( metadata.name, {
	edit: Edit,
	// Only the card template is saved in the post: PropertyGrid::cards() repeats it for every property.
	save: () => <InnerBlocks.Content />,
} );
