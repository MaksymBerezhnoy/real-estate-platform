import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';

// The editor shows the photo and the texts one under another: the scene needs a page that scrolls.
export default function Edit( { attributes: { photo } } ) {
	const { children, ...props } = useInnerBlocksProps(
		useBlockProps( { className: 'mbre-photo-story is-in-editor' } )
	);

	return (
		<div { ...props }>
			<div className="mbre-photo-story__stage">
				{ photo && (
					<img
						className="mbre-photo-story__photo"
						src={ photo }
						alt=""
					/>
				) }
			</div>
			{ children }
		</div>
	);
}
