import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';
import './style.scss';

// Without "save" the post keeps only the attributes: render.php prints the block.
registerBlockType( metadata.name, { edit: Edit } );
