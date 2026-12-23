import { dateI18n, getSettings } from '@wordpress/date';
import { __ } from '@wordpress/i18n';

import { formatNumber } from './format-number';

const getNumber = ( number ) =>
	number === null
		? __( 'Could not be counted', 'mb-real-estate' )
		: formatNumber( number );

/**
 * The numbers of the index and its technical messages.
 *
 * @param {Object} props        Properties.
 * @param {Object} props.status Answer of GET /mbre/v1/index.
 * @return {Element} Element.
 */
const Numbers = ( { status } ) => {
	// Without a table there is nothing to count; the text of Site Health says so.
	const hasNoTable = status.rows === null && status.is_matching === false;

	return (
		<>
			<table className="widefat striped">
				<tbody>
					<tr>
						<th scope="row">
							{ __( 'Published properties', 'mb-real-estate' ) }
						</th>
						<td>{ getNumber( status.published ) }</td>
					</tr>
					<tr>
						<th scope="row">
							{ __(
								'Properties in the index',
								'mb-real-estate'
							) }
						</th>
						<td>{ hasNoTable ? '—' : getNumber( status.rows ) }</td>
					</tr>
					<tr>
						<th scope="row">
							{ __( 'Last rebuild', 'mb-real-estate' ) }
						</th>
						<td>
							{ status.last_rebuild
								? dateI18n(
										getSettings().formats.datetime,
										status.last_rebuild
									)
								: '—' }
						</td>
					</tr>
				</tbody>
			</table>

			{ status.problems.length > 0 && (
				<details>
					<summary>
						{ __( 'Technical details', 'mb-real-estate' ) }
					</summary>
					<ul>
						{ status.problems.map( ( problem, index ) => (
							<li key={ index }>{ problem }</li>
						) ) }
					</ul>
				</details>
			) }
		</>
	);
};

export default Numbers;
