import { speak } from '@wordpress/a11y';
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { Button, Flex, FlexItem, Spinner } from '@wordpress/components';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

import { addPhotos, movePhoto, removePhoto } from './photo-list';
import './photos-panel.scss';

const POST_TYPE = 'mbre_property';

// The REST field of the PhotosField PHP class, and its limit printed by PropertyPanel.
const FIELD = 'mbre_photos';
const MAX_PHOTOS = window.mbreMaxPhotos ?? 50;

const Photo = ( {
	id,
	position,
	total,
	focusRequest,
	onMove,
	onRemove,
	dragProps,
	className,
} ) => {
	// One request per photo, cached by the editor's data store for the whole session.
	const { media, isLoading } = useSelect(
		( select ) => ( {
			media: select( coreStore ).getEntityRecord( 'root', 'media', id ),
			isLoading: ! select( coreStore ).hasFinishedResolution(
				'getEntityRecord',
				[ 'root', 'media', id ]
			),
		} ),
		[ id ]
	);
	const moveUpRef = useRef();
	const moveDownRef = useRef();

	// A moved photo's buttons leave the DOM and come back, which takes the keyboard focus away.
	useEffect( () => {
		if ( focusRequest?.id === id ) {
			const ref = focusRequest.direction < 0 ? moveUpRef : moveDownRef;
			ref.current?.focus();
		}
	}, [ focusRequest, id ] );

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
					ref={ moveUpRef }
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
					ref={ moveDownRef }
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
	// The photo whose move button should get the focus back after a move from the keyboard.
	const [ focusRequest, setFocusRequest ] = useState( null );
	// Positions of the dragged photo and of the photo under the mouse.
	const [ drag, setDrag ] = useState( null );
	const addButtonRef = useRef();
	const { createWarningNotice } = useDispatch( noticesStore );

	if ( ! Array.isArray( photoIds ) ) {
		return null;
	}

	const move = ( from, to ) => {
		setPhotoIds( movePhoto( photoIds, from, to ) );
		speak(
			sprintf(
				/* translators: 1: new position of the photo, 2: number of photos. */
				__( 'Photo moved to position %1$d of %2$d.', 'mb-real-estate' ),
				to + 1,
				photoIds.length
			)
		);
	};

	const moveWithKeyboard = ( from, to ) => {
		move( from, to );
		setFocusRequest( { id: photoIds[ from ], direction: to - from } );
	};

	const remove = ( position ) => {
		setPhotoIds( removePhoto( photoIds, position ) );
		speak( __( 'Photo removed.', 'mb-real-estate' ) );
		addButtonRef.current?.focus();
	};

	const add = ( media ) => {
		const result = addPhotos(
			photoIds,
			media.map( ( { id } ) => id ),
			MAX_PHOTOS
		);

		setPhotoIds( result.ids );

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
					'The first photo is the main one: it becomes the featured image and is shown on property cards. Drag photos or use the arrows to change the order.',
					'mb-real-estate'
				) }
			</p>
			{ photoIds.length > 0 && (
				<ol className="mbre-photos">
					{ photoIds.map( ( id, position ) => (
						<Photo
							key={ id }
							id={ id }
							position={ position }
							total={ photoIds.length }
							focusRequest={ focusRequest }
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
