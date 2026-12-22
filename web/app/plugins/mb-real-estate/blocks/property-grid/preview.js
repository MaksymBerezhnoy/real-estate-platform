import { getBlockType } from '@wordpress/blocks';
import { Disabled, Placeholder, Spinner } from '@wordpress/components';
import { RawHTML, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useServerSideRender } from '@wordpress/server-side-render';

import { usePreviewQueryArgs } from '../../editor/server-preview/use-preview-query-args';
import metadata from './block.json';
import { hasCards } from './has-cards.mjs';

const GridPlaceholder = ( props ) => (
	<Placeholder
		icon={ metadata.icon }
		label={ getBlockType( metadata.name ).title }
		{ ...props }
	/>
);

// Pass only the attributes that change the picture: others would reload it for nothing.
export function Preview( {
	attributes,
	urlQueryArgs,
	emptyText = __(
		'There are no published properties to show.',
		'mb-real-estate'
	),
} ) {
	const { content, status, error } = useServerSideRender( {
		block: metadata.name,
		attributes,
		urlQueryArgs,
	} );
	const [ html, setHtml ] = useState( null );

	// The hook drops the content while it loads: the last preview stays on the screen.
	useEffect( () => {
		if ( status === 'success' ) {
			setHtml( content );
		}
	}, [ status, content ] );

	if ( status === 'error' ) {
		return <GridPlaceholder instructions={ error } />;
	}

	if ( html === null ) {
		return (
			<GridPlaceholder>
				<Spinner />
			</GridPlaceholder>
		);
	}

	// Without the filters an empty grid is only a wrapper; with them the server explains it itself.
	if ( ! attributes.showFilters && ! hasCards( html ) ) {
		return <GridPlaceholder instructions={ emptyText } />;
	}

	return (
		<Disabled style={ { opacity: status === 'success' ? 1 : 0.3 } }>
			<RawHTML>{ html }</RawHTML>
		</Disabled>
	);
}

export function SimilarPreview( { count, headingLevel, context } ) {
	const urlQueryArgs = usePreviewQueryArgs( context );

	if ( ! urlQueryArgs.post_id ) {
		return (
			<GridPlaceholder
				instructions={ __(
					'The properties similar to the current one appear here on the page of a property.',
					'mb-real-estate'
				) }
			/>
		);
	}

	return (
		<Preview
			attributes={ { similar: true, count, headingLevel } }
			urlQueryArgs={ urlQueryArgs }
			emptyText={ __(
				'There are no similar properties. This one must be published without a password and have a type, a district and a price, and the search index must be built.',
				'mb-real-estate'
			) }
		/>
	);
}
