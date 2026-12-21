// Operations on the list of photo IDs. None changes the array it gets: React state is never changed in place.

const isPosition = ( ids, position ) => position >= 0 && position < ids.length;

// Moves the photo at one position to another. A position outside the list changes nothing.
export const movePhoto = ( ids, from, to ) => {
	if ( from === to || ! isPosition( ids, from ) || ! isPosition( ids, to ) ) {
		return ids;
	}

	const result = [ ...ids ];
	const [ id ] = result.splice( from, 1 );
	result.splice( to, 0, id );

	return result;
};

export const removePhoto = ( ids, position ) =>
	ids.filter( ( id, index ) => index !== position );

// Appends the photos that are not in the list yet, while there is room for them.
export const addPhotos = ( ids, newIds, limit ) => {
	const fresh = [ ...new Set( newIds ) ].filter(
		( id ) => ! ids.includes( id )
	);
	const room = Math.max( 0, limit - ids.length );

	return {
		ids: [ ...ids, ...fresh.slice( 0, room ) ],
		skipped: Math.max( 0, fresh.length - room ),
	};
};

// Splits the images chosen in the media modal. An image attached to another post cannot join the
// gallery, and the server would reject the whole list. The modal gives the parent as uploadedTo.
export const splitSelection = ( media, ids, postId ) => {
	const chosen = media.filter( ( { id } ) => ! ids.includes( id ) );
	const isElsewhere = ( { uploadedTo } ) =>
		Number( uploadedTo ) > 0 && Number( uploadedTo ) !== postId;

	return {
		ids: chosen
			.filter( ( item ) => ! isElsewhere( item ) )
			.map( ( { id } ) => id ),
		attachedElsewhere: chosen.filter( isElsewhere ).length,
	};
};
