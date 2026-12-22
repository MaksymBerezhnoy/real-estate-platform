import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import { ServerSideRender } from '@wordpress/server-side-render';

import metadata from './block.json';

// Disabled makes the preview inert: the form cannot be focused, filled in or submitted.
export default function Edit() {
	return (
		<div { ...useBlockProps() }>
			<Disabled>
				<ServerSideRender block={ metadata.name } />
			</Disabled>
		</div>
	);
}
