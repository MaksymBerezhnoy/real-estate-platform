import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';

import { getPreviewQueryArgs } from './query-args';

/**
 * Returns the query arguments of a server preview. They change when the property is saved.
 *
 * @param {Object} context          Block context.
 * @param {number} context.postId   Post ID.
 * @param {string} context.postType Post type.
 * @return {Object} Arguments, none when the block is not in a property.
 */
export const usePreviewQueryArgs = ( { postId, postType } ) =>
	useSelect(
		( select ) =>
			getPreviewQueryArgs(
				{ postId, postType },
				select( coreStore ).getEntityRecord
			),
		[ postId, postType ]
	);
