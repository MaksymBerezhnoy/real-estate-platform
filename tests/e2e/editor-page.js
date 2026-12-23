import { expect } from '@playwright/test';

/**
 * The editor of a property. Needs a site with the admin in English, such as the one in GitHub Actions.
 */
export class EditorPage {
	static async logIn( page, password ) {
		// Without the parameter the form is in the language of the site, Ukrainian. The admin itself stays English.
		await page.goto( '/wp/wp-login.php?wp_lang=en_US' );
		const username = page.getByRole( 'textbox', {
			name: 'Username or Email Address',
		} );
		// A script of the page moves the focus here a moment after the load. In the middle of typing it would
		// send the password to this field.
		await expect( username ).toBeFocused();
		await username.fill( 'admin' );
		await page
			.getByRole( 'textbox', { name: 'Password' } )
			.fill( password );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
		await expect( page ).toHaveURL( /\/wp-admin\// );
	}

	static async open( page, id ) {
		await page.goto( `/wp/wp-admin/post.php?post=${ id }&action=edit` );
		const editor = new EditorPage( page );
		await editor.waitUntilReady();

		return editor;
	}

	// Opens an empty page in a language. Nothing is saved until the editor saves it.
	static async openNewPage( page, language ) {
		await page.goto(
			`/wp/wp-admin/post-new.php?post_type=page&new_lang=${ language }`
		);
		const editor = new EditorPage( page );
		await editor.waitUntilReady();

		return editor;
	}

	constructor( page ) {
		const settings = page.getByRole( 'region', {
			name: 'Editor settings',
		} );

		this.page = page;
		this.canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		this.panelToggle = settings.getByRole( 'button', {
			name: 'Property details',
		} );
		this.price = settings.getByRole( 'spinbutton', {
			name: 'Price',
			exact: true,
		} );
		this.saveButton = page
			.getByRole( 'region', { name: 'Editor top bar' } )
			.getByRole( 'button', { name: 'Save', exact: true } );
		// The amount is the next element after its name.
		this.monthlyPayment = this.block( 'mbre/mortgage-calculator' )
			.getByText( 'Monthly payment', { exact: true } )
			.locator( 'xpath=following-sibling::*[1]' );
	}

	// Also closes the guide that a new user sees over the editor.
	async waitUntilReady() {
		await this.page.waitForFunction( () =>
			window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
		);
		await this.page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/preferences' )
				.set( 'core/edit-post', 'welcomeGuide', false )
		);
		// Blocks added before the canvas has the saved content could be lost when it loads.
		await expect(
			this.canvas.getByRole( 'textbox', { name: 'Add title' } )
		).toBeVisible( { timeout: 15_000 } );
	}

	// The editor remembers whether the panel is open.
	async openDetails() {
		await expect( this.panelToggle ).toBeVisible();
		const isOpen = await this.panelToggle.getAttribute( 'aria-expanded' );

		if ( isOpen === 'false' ) {
			await this.panelToggle.click();
		}
		await expect( this.price ).toBeVisible();
	}

	// Returns the answer of the server: a refused save would otherwise look like an old preview.
	async save( id ) {
		const response = this.page.waitForResponse(
			( candidate ) =>
				[ 'POST', 'PUT' ].includes( candidate.request().method() ) &&
				new URL( candidate.url() ).pathname.endsWith(
					`/wp/v2/properties/${ id }`
				)
		);
		await this.saveButton.click();

		return response;
	}

	// Not through the inserter: the test is about the previews. Nothing is selected, so the sidebar stays
	// on the property.
	async addBlocks( ...blocks ) {
		await this.page.evaluate( ( list ) => {
			const { blocks: api, data } = window.wp;
			data.dispatch( 'core/block-editor' ).insertBlocks(
				list.map( ( [ name, attributes ] ) =>
					api.createBlock( name, attributes )
				),
				undefined,
				undefined,
				false
			);
		}, blocks );
	}

	// The last one: an earlier run may have left the same block in the property.
	block( name ) {
		return this.canvas.locator( `[data-type="${ name }"]` ).last();
	}
}
