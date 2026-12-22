import { createRoot } from '@wordpress/element';

import IndexPage from './index-page';

// Printed by the IndexPage PHP class. The script is in the footer, so the element is already there.
createRoot( document.querySelector( '.index_page__js' ) ).render(
	<IndexPage />
);
