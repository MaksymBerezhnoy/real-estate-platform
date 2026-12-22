const POST_TYPE = 'mbre_property';

/**
 * Builds the query arguments of a server preview from the context of a block.
 *
 * The renderer ignores the date: a new one changes the address, so the preview is requested again.
 *
 * @param {Object}                                                             context
 * @param {number}                                                             context.postId   Post ID.
 * @param {string}                                                             context.postType Post type.
 * @param {( kind: string, name: string, id: number ) => ( Object|undefined )} getEntityRecord  Selector of the core store, which returns saved values without edits.
 * @return {Object} Arguments, none when the block is not in a property.
 */
export const getPreviewQueryArgs = (
	{ postId, postType },
	getEntityRecord
) => {
	if ( ! postId || postType !== POST_TYPE ) {
		return {};
	}

	const modified = getEntityRecord( 'postType', POST_TYPE, postId )?.modified;

	return {
		post_id: postId,
		...( modified && { mbre_modified: modified } ),
	};
};
