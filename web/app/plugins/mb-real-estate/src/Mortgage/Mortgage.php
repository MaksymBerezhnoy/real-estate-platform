<?php
/**
 * Mortgage.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Mortgage;

defined( 'ABSPATH' ) || exit;

/**
 * Mortgage with equal monthly payments, in whole US dollars. calculation.mjs repeats the formula.
 */
final class Mortgage {

	public const DEFAULT_DOWN_PERCENT = 30;

	public const DEFAULT_YEARS = 15;

	public const DEFAULT_RATE = 15.0;

	/**
	 * Down payment.
	 *
	 * @var int
	 */
	public readonly int $down_payment;

	/**
	 * Loan amount.
	 *
	 * @var int
	 */
	public readonly int $loan;

	/**
	 * Monthly payment.
	 *
	 * @var int
	 */
	public readonly int $monthly_payment;

	/**
	 * Calculates the mortgage.
	 *
	 * @param int   $price        Property price.
	 * @param int   $down_percent Down payment in percent of the price.
	 * @param int   $years        Term in years, at least 1.
	 * @param float $rate         Annual rate in percent.
	 */
	public function __construct( int $price, int $down_percent = self::DEFAULT_DOWN_PERCENT, int $years = self::DEFAULT_YEARS, float $rate = self::DEFAULT_RATE ) {
		$this->down_payment = (int) round( $price * $down_percent / 100 );
		$this->loan         = $price - $this->down_payment;

		$months       = $years * 12;
		$monthly_rate = $rate / 100 / 12;

		// Without interest the annuity formula would divide zero by zero.
		$payment = 0.0 === $monthly_rate
			? $this->loan / $months
			: $this->loan * $monthly_rate / ( 1 - ( 1 + $monthly_rate ) ** -$months );

		$this->monthly_payment = (int) round( $payment );
	}
}
