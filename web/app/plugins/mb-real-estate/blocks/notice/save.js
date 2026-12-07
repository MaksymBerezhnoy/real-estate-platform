import { RichText, useBlockProps } from '@wordpress/block-editor';

/**
 * Markup stored in the post content.
 *
 * @param {Object} props            Block props.
 * @param {Object} props.attributes Attribute values to save.
 */
export default function save( { attributes } ) {
	const { content, tone, showIcon } = attributes;
	const className = showIcon
		? `is-tone-${ tone } has-icon`
		: `is-tone-${ tone }`;
	const blockProps = useBlockProps.save( { className } );

	return (
		<div { ...blockProps }>
			<RichText.Content
				tagName="p"
				className="wp-block-mbre-notice__content"
				value={ content }
			/>
		</div>
	);
}
