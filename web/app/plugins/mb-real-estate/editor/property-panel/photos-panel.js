import { speak } from '@wordpress/a11y';
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { Button, Flex, FlexItem, Spinner } from '@wordpress/components';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

import {
	addPhotos,
	movePhoto,
	removePhoto,
	splitSelection,
} from './photo-list';
import './photos-panel.scss';

const POST_TYPE = 'mbre_property';

// The REST field of the PhotosField PHP class, and its limit printed by PropertyPanel.
const FIELD = 'mbre_photos';
const MAX_PHOTOS = window.mbreMaxPhotos ?? 50;

// Loads the photos that the panel opens with in one request. The rows wait for it: a row that asks
// for its photo first sends a request of its own. A photo added later is loaded by its row.
const useInitialPhotos = ( photoIds ) => {
	const [ initialIds, setInitialIds ] = useState( photoIds );

	useEffect( () => {
		if ( initialIds === undefined && photoIds !== undefined ) {
			setInitialIds( photoIds );
		}
	}, [ initialIds, photoIds ] );

	return useSelect(
		( select ) => {
			if ( ! initialIds?.length ) {
				return initialIds === undefined;
			}

			const query = { include: initialIds, per_page: initialIds.length };
			select( coreStore ).getEntityRecords(
				'postType',
				'attachment',
				query
			);

			return ! select( coreStore ).hasFinishedResolution(
				'getEntityRecords',
				[ 'postType', 'attachment', query ]
			);
		},
		[ initialIds ]
	);
};

const Photo = ( {
	id,
	position,
	total,
	focusRequest,
	onFocused,
	onMove,
	onRemove,
	dragProps,
	className,
} ) => {
	// Found in the store after the first request of the panel, or loaded on its own.
	const { media, isLoading } = useSelect(
		( select ) => ( {
			media: select( coreStore ).getEntityRecord(
				'postType',
				'attachment',
				id
			),
			isLoading: ! select( coreStore ).hasFinishedResolution(
				'getEntityRecord',
				[ 'postType', 'attachment', id ]
			),
		} ),
		[ id ]
	);
	const buttonRefs = {
		up: useRef(),
		down: useRef(),
		remove: useRef(),
	};

	// A moved row leaves the DOM and comes back, and a removed one is gone: either takes the focus away.
	// The request is cleared once used, so a row that is shown again later does not take the focus.
	useEffect( () => {
		if ( focusRequest?.id === id ) {
			buttonRefs[ focusRequest.button ].current?.focus();
			onFocused();
		}
	} );

	const number = position + 1;
	const thumbnail =
		media?.media_details?.sizes?.thumbnail?.source_url ?? media?.source_url;

	return (
		<li className={ className } draggable { ...dragProps }>
			<Flex gap={ 2 }>
				<FlexItem className="mbre-photos__thumbnail">
					{ isLoading && <Spinner /> }
					{ thumbnail && (
						<img
							src={ thumbnail }
							alt={ media.alt_text ?? '' }
							draggable={ false }
						/>
					) }
				</FlexItem>
				<FlexItem isBlock className="mbre-photos__label">
					{ position === 0
						? __( 'Main photo', 'mb-real-estate' )
						: sprintf(
								/* translators: %d: position of the photo in the gallery. */
								__( 'Photo %d', 'mb-real-estate' ),
								number
							) }
				</FlexItem>
				<Button
					ref={ buttonRefs.up }
					size="small"
					icon="arrow-up-alt2"
					label={ sprintf(
						/* translators: %d: position of the photo in the gallery. */
						__( 'Move photo %d up', 'mb-real-estate' ),
						number
					) }
					disabled={ position === 0 }
					accessibleWhenDisabled
					onClick={ () => onMove( position, position - 1 ) }
				/>
				<Button
					ref={ buttonRefs.down }
					size="small"
					icon="arrow-down-alt2"
					label={ sprintf(
						/* translators: %d: position of the photo in the gallery. */
						__( 'Move photo %d down', 'mb-real-estate' ),
						number
					) }
					disabled={ position === total - 1 }
					accessibleWhenDisabled
					onClick={ () => onMove( position, position + 1 ) }
				/>
				<Button
					ref={ buttonRefs.remove }
					size="small"
					icon="no-alt"
					label={ sprintf(
						/* translators: %d: position of the photo in the gallery. */
						__( 'Remove photo %d', 'mb-real-estate' ),
						number
					) }
					onClick={ () => onRemove( position ) }
				/>
			</Flex>
		</li>
	);
};

const PhotosPanel = ( { postId } ) => {
	const [ photoIds, setPhotoIds ] = useEntityProp(
		'postType',
		POST_TYPE,
		FIELD,
		postId
	);
	// The row and the button ("up", "down" or "remove") that get the focus after a keyboard action.
	const [ focusRequest, setFocusRequest ] = useState( null );
	const clearFocusRequest = useCallback( () => setFocusRequest( null ), [] );
	// Positions of the dragged photo and of the photo under the mouse.
	const [ drag, setDrag ] = useState( null );
	const addButtonRef = useRef();
	const { createWarningNotice } = useDispatch( noticesStore );
	const isLoading = useInitialPhotos( photoIds );

	if ( ! Array.isArray( photoIds ) ) {
		return null;
	}

	// Returns whether the photo moved: a drop on its own place changes nothing.
	const move = ( from, to ) => {
		const next = movePhoto( photoIds, from, to );

		if ( next === photoIds ) {
			return false;
		}

		setPhotoIds( next );
		speak(
			sprintf(
				/* translators: 1: new position of the photo, 2: number of photos. */
				__( 'Photo moved to position %1$d of %2$d.', 'mb-real-estate' ),
				to + 1,
				photoIds.length
			)
		);

		return true;
	};

	const moveWithKeyboard = ( from, to ) => {
		if ( move( from, to ) ) {
			setFocusRequest( {
				id: photoIds[ from ],
				button: to < from ? 'up' : 'down',
			} );
		}
	};

	const remove = ( position ) => {
		const next = removePhoto( photoIds, position );
		// The photo that takes the removed one's place, else the one before it.
		const neighbour = next[ position ] ?? next[ position - 1 ];

		setPhotoIds( next );
		speak( __( 'Photo removed.', 'mb-real-estate' ) );

		if ( neighbour === undefined ) {
			// Hidden from users who cannot upload: then the focus has nowhere to go in the panel.
			addButtonRef.current?.focus();
		} else {
			setFocusRequest( { id: neighbour, button: 'remove' } );
		}
	};

	const add = ( media ) => {
		const selection = splitSelection( media, photoIds, postId );
		const result = addPhotos( photoIds, selection.ids, MAX_PHOTOS );

		setPhotoIds( result.ids );

		if ( selection.attachedElsewhere > 0 ) {
			createWarningNotice(
				sprintf(
					/* translators: %d: number of images that were not added. */
					_n(
						'%d image belongs to another post and was not added.',
						'%d images belong to other posts and were not added.',
						selection.attachedElsewhere,
						'mb-real-estate'
					),
					selection.attachedElsewhere
				),
				{ type: 'snackbar' }
			);
		}

		if ( result.skipped > 0 ) {
			createWarningNotice(
				sprintf(
					/* translators: %d: largest number of photos. */
					__(
						'A property can have up to %d photos. The rest were not added.',
						'mb-real-estate'
					),
					MAX_PHOTOS
				),
				{ type: 'snackbar' }
			);
		}
	};

	// Native drag and drop: the browser moves nothing, the list is reordered on drop.
	const getDragProps = ( position ) => ( {
		onDragStart: ( event ) => {
			event.dataTransfer.effectAllowed = 'move';
			// Firefox starts dragging only with some data.
			event.dataTransfer.setData( 'text/plain', String( position ) );
			setDrag( { from: position, over: position } );
		},
		onDragOver: ( event ) => {
			if ( drag ) {
				event.preventDefault();

				if ( drag.over !== position ) {
					setDrag( { ...drag, over: position } );
				}
			}
		},
		onDrop: ( event ) => {
			event.preventDefault();

			if ( drag ) {
				move( drag.from, position );
			}

			setDrag( null );
		},
		onDragEnd: () => setDrag( null ),
	} );

	const getClassName = ( position ) => {
		const classes = [ 'mbre-photos__item' ];

		if ( drag?.from === position ) {
			classes.push( 'is-dragged' );
		} else if ( drag?.over === position ) {
			classes.push( 'is-drop-target' );
		}

		return classes.join( ' ' );
	};

	return (
		<PluginDocumentSettingPanel
			name="property-photos"
			title={ __( 'Photos', 'mb-real-estate' ) }
		>
			<p className="mbre-photos__help">
				{ __(
					'The first photo is the main one: it becomes the featured image and is shown on property cards. Drag photos or use the arrows to change the order. A removed photo stays in the media library. Deleting the property permanently deletes its attached photos, except featured images of other posts.',
					'mb-real-estate'
				) }
			</p>
			{ isLoading && <Spinner /> }
			{ ! isLoading && photoIds.length > 0 && (
				<ol className="mbre-photos">
					{ photoIds.map( ( id, position ) => (
						<Photo
							key={ id }
							id={ id }
							position={ position }
							total={ photoIds.length }
							focusRequest={ focusRequest }
							onFocused={ clearFocusRequest }
							onMove={ moveWithKeyboard }
							onRemove={ remove }
							dragProps={ getDragProps( position ) }
							className={ getClassName( position ) }
						/>
					) ) }
				</ol>
			) }
			<MediaUploadCheck>
				<MediaUpload
					title={ __( 'Add photos', 'mb-real-estate' ) }
					allowedTypes={ [ 'image' ] }
					multiple="add"
					onSelect={ add }
					render={ ( { open } ) => (
						<Button
							ref={ addButtonRef }
							variant="secondary"
							__next40pxDefaultSize
							disabled={ photoIds.length >= MAX_PHOTOS }
							accessibleWhenDisabled
							onClick={ open }
						>
							{ __( 'Add photos', 'mb-real-estate' ) }
						</Button>
					) }
				/>
			</MediaUploadCheck>
		</PluginDocumentSettingPanel>
	);
};

export default PhotosPanel;
