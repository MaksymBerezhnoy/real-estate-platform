import { RichText, useBlockProps } from '@wordpress/block-editor';

import getClassName from './get-class-name';

/**
 * Markup stored in the post content.
 *
 * @param {Object} props            Block props.
 * @param {Object} props.attributes Attribute values to save.
 * @return {Element} Saved markup.
 */
export default function save( { attributes } ) {
	const blockProps = useBlockProps.save( {
		className: getClassName( attributes ),
	} );

	return (
		<div { ...blockProps }>
			<RichText.Content
				tagName="p"
				className="wp-block-mbre-notice__content"
				value={ attributes.content }
			/>
		</div>
	);
}
