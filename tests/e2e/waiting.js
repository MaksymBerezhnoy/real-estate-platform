/**
 * Watches an element of the waiting indicator with every frame.
 *
 * @param {import('@playwright/test').Locator} locator The element.
 * @return {Promise<() => Promise<boolean>>} Stops watching and says whether the element was ever in sight.
 */
export const watchForFlash = async ( locator ) => {
	const seen = await locator.evaluateHandle( ( element ) => {
		const result = { wasVisible: false, isDone: false };
		const look = () => {
			result.wasVisible ||=
				window.getComputedStyle( element ).visibility === 'visible';

			if ( ! result.isDone ) {
				window.requestAnimationFrame( look );
			}
		};
		look();

		return result;
	} );

	return () =>
		seen.evaluate( ( result ) => {
			result.isDone = true;

			return result.wasVisible;
		} );
};

/**
 * Reads the name of the animation of an element or of its ::before.
 *
 * @param {import('@playwright/test').Locator} locator The element.
 * @param {string}                             pseudo  '::before', or nothing for the element itself.
 */
export const readAnimation = ( locator, pseudo = '' ) =>
	locator.evaluate(
		( element, part ) =>
			window.getComputedStyle( element, part || null ).animationName,
		pseudo
	);
