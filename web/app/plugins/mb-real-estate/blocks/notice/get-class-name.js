/**
 * Builds the modifier classes shared by the editor and the saved markup.
 *
 * @param {Object}  attributes          Block attributes.
 * @param {string}  attributes.tone     Notice tone.
 * @param {boolean} attributes.showIcon Whether the icon is shown.
 * @return {string} Class names.
 */
export default function getClassName( { tone, showIcon } ) {
	return showIcon ? `is-tone-${ tone } has-icon` : `is-tone-${ tone }`;
}
