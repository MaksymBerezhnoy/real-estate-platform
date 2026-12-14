import { getBlockType } from '@wordpress/blocks';
import { Disabled, Placeholder, Spinner } from '@wordpress/components';
import { RawHTML, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useServerSideRender } from '@wordpress/server-side-render';

import metadata from './block.json';

const GridPlaceholder = ( props ) => (
	<Placeholder
		icon={ metadata.icon }
		label={ getBlockType( metadata.name ).title }
		{ ...props }
	/>
);

export default function Preview( { count, sort, showFilters } ) {
	// Only what changes the picture: other settings would reload it for nothing.
	const { content, status, error } = useServerSideRender( {
		block: metadata.name,
		attributes: { count, sort, showFilters },
	} );
	const [ html, setHtml ] = useState( '' );

	// The hook drops the content while it loads: the last preview stays on the screen.
	useEffect( () => {
		if ( status === 'success' ) {
			setHtml( content );
		}
	}, [ status, content ] );

	if ( status === 'error' ) {
		return <GridPlaceholder instructions={ error } />;
	}

	if ( ! html ) {
		return (
			<GridPlaceholder>
				<Spinner />
			</GridPlaceholder>
		);
	}

	// Without the filters an empty grid is only a wrapper; with them the server explains it itself.
	if ( ! showFilters && ! html.includes( 'mbre-property-grid__list' ) ) {
		return (
			<GridPlaceholder
				instructions={ __(
					'There are no published properties to show.',
					'mb-real-estate'
				) }
			/>
		);
	}

	return (
		<Disabled style={ { opacity: status === 'success' ? 1 : 0.3 } }>
			<RawHTML>{ html }</RawHTML>
		</Disabled>
	);
}
