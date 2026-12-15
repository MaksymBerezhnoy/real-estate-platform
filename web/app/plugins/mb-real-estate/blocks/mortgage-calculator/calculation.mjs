/**
 * Calculates a mortgage with equal monthly payments. The Mortgage class repeats the formula in PHP.
 *
 * @param {Object} terms
 * @param {number} terms.price Property price.
 * @param {number} terms.down  Down payment in percent of the price.
 * @param {number} terms.years Term in years, at least 1.
 * @param {number} terms.rate  Annual rate in percent.
 * @return {{downPayment: number, loan: number, monthlyPayment: number}} Whole US dollars.
 */
export const getMortgage = ( { price, down, years, rate } ) => {
	const downPayment = Math.round( ( price * down ) / 100 );
	const loan = price - downPayment;
	const months = years * 12;
	const monthlyRate = rate / 100 / 12;

	// Without interest the annuity formula would divide zero by zero.
	const payment =
		monthlyRate === 0
			? loan / months
			: ( loan * monthlyRate ) / ( 1 - ( 1 + monthlyRate ) ** -months );

	return { downPayment, loan, monthlyPayment: Math.round( payment ) };
};

/**
 * Formats an amount the way Figures::money() does in PHP.
 *
 * @param {number} amount Whole US dollars.
 * @return {string} Amount with non-breaking spaces between thousands.
 */
export const formatMoney = ( amount ) =>
	'$' + String( amount ).replace( /\B(?=(\d{3})+$)/g, '\u00a0' );

/**
 * Returns the texts of the calculator. render.php builds the same ones for the first view.
 *
 * @param {Object} context Context of the block.
 * @return {Object} Texts by name.
 */
export const getLabels = ( context ) => {
	const { down, years, rate, yearLabels, decimalPoint } = context;
	const { downPayment, loan, monthlyPayment } = getMortgage( context );

	return {
		down: `${ down }% · ${ formatMoney( downPayment ) }`,
		years: yearLabels[ years ],
		rate: `${ String( rate ).replace( '.', decimalPoint ) }%`,
		monthlyPayment: formatMoney( monthlyPayment ),
		loan: formatMoney( loan ),
	};
};
