import { RichText, useBlockProps } from '@wordpress/block-editor';

import Icon from './icon';

/**
 * Markup stored in the post content.
 *
 * @param {Object} props            Block props.
 * @param {Object} props.attributes Attribute values to save.
 */
export default function save( { attributes } ) {
	const { content, tone, showIcon } = attributes;
	const blockProps = useBlockProps.save( { className: `is-tone-${ tone }` } );

	return (
		<div { ...blockProps }>
			{ showIcon && <Icon /> }
			<RichText.Content
				tagName="p"
				className="wp-block-mbre-notice__content"
				value={ content }
			/>
		</div>
	);
}
