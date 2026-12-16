import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';
import './style.scss';

// Without "save" the post keeps only the block comment: render.php prints the form.
registerBlockType( metadata.name, { edit: Edit } );
