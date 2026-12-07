import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';
import './style.scss';

registerBlockType( metadata.name, {
	edit: Edit,
	// The block is dynamic: render.php prints it, nothing is saved in the post.
	save: () => null,
} );
