import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	Flex,
	Notice,
	ProgressBar,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { formatNumber } from './format-number';
import Numbers from './numbers';
import { getPercent } from './percent';
import { rebuild } from './rebuild';

const NOTICE_STATUS = {
	good: 'success',
	recommended: 'warning',
	critical: 'error',
};

// The first error stays: a failed rebuild matters more than the state that could not be read after it.
const loadStatus = ( setStatus, setError ) =>
	apiFetch( { path: '/mbre/v1/index' } ).then( setStatus, ( reason ) => {
		setStatus( false );
		setError( ( previous ) => previous ?? reason );
	} );

const send = ( path, data ) => apiFetch( { path, data, method: 'POST' } );

const getCount = ( { processed, total } ) =>
	sprintf(
		/* translators: 1: number of processed properties. 2: number of all properties. */
		__( '%1$s of %2$s properties.', 'mb-real-estate' ),
		formatNumber( processed ),
		formatNumber( total )
	);

const getErrorMessage = ( { code, message } ) => {
	switch ( code ) {
		case 'mbre_index_rebuild_stalled':
			return __(
				'The rebuild does not move: the server cannot save its progress.',
				'mb-real-estate'
			);
		// A fatal error of PHP: WordPress describes it in HTML.
		case 'internal_server_error':
			return __(
				'The server has stopped with an error. Its log has the details.',
				'mb-real-estate'
			);
		default:
			return message;
	}
};

const IndexPage = () => {
	// The answer of the server, null while the page waits for it, false when there is none.
	const [ status, setStatus ] = useState( null );
	// The rebuild started on this page, null when there was none.
	const [ progress, setProgress ] = useState( null );
	// The last error of a request, null when it succeeded.
	const [ error, setError ] = useState( null );

	useEffect( () => {
		loadStatus( setStatus, setError );
	}, [] );

	const refresh = () => {
		setStatus( null );
		setProgress( null );
		setError( null );
		loadStatus( setStatus, setError );
	};

	const start = async ( isForced ) => {
		setError( null );
		setProgress( { processed: 0, total: 0, is_done: false } );
		speak( __( 'The rebuild has started.', 'mb-real-estate' ) );

		try {
			await rebuild( send, isForced, setProgress );
		} catch ( reason ) {
			setProgress( null );
			setError( reason );
		}

		// The old state is not true any more, also after an error: the new index may be in place all the same.
		setStatus( null );
		loadStatus( setStatus, setError );
	};

	// Everything below follows from the three states.
	const isWorking = progress !== null && ! progress.is_done;
	const isLoading = status === null;
	const running =
		status && status.running && ! status.running.is_abandoned
			? status.running
			: null;
	// A repair in the background gives way by itself.
	const isForced = running !== null && ! running.is_background;
	// Site Health does not compare the numbers.
	const isDifferent =
		status &&
		status.summary.status === 'good' &&
		status.is_matching === false &&
		running === null;

	return (
		<Card>
			<CardBody>
				<Flex direction="column" gap={ 4 }>
					{ error && (
						<Notice status="error" isDismissible={ false }>
							<p>{ getErrorMessage( error ) }</p>
							{ /* WordPress itself puts an object here, for example for a wrong parameter. */ }
							{ typeof error.data?.details === 'string' && (
								<p>{ error.data.details }</p>
							) }
						</Notice>
					) }

					{ progress?.is_done && (
						<Notice status="success" isDismissible={ false }>
							{ __( 'The index is rebuilt.', 'mb-real-estate' ) }
						</Notice>
					) }

					{ isLoading && <Spinner /> }

					{ /* Silent: they would interrupt the announcement of the start, the end or an error. */ }
					{ isDifferent && (
						<Notice
							status="warning"
							spokenMessage=""
							isDismissible={ false }
						>
							{ __(
								'The search works, but its index and the site have different numbers of properties. Rebuild the index.',
								'mb-real-estate'
							) }
						</Notice>
					) }

					{ status && ! isDifferent && (
						<Notice
							status={ NOTICE_STATUS[ status.summary.status ] }
							spokenMessage=""
							isDismissible={ false }
						>
							<p>
								<strong>{ status.summary.label }</strong>
							</p>
							{ status.summary.paragraphs.map(
								( paragraph, index ) => (
									<p key={ index }>{ paragraph }</p>
								)
							) }
						</Notice>
					) }

					{ status && <Numbers status={ status } /> }

					{ isWorking && (
						<div>
							<ProgressBar
								value={ getPercent(
									progress.processed,
									progress.total
								) }
								aria-label={ __(
									'Rebuild of the index',
									'mb-real-estate'
								) }
							/>
							<p>
								{ progress.total > 0 && getCount( progress ) }{ ' ' }
								{ __(
									'Keep this page open until the end.',
									'mb-real-estate'
								) }{ ' ' }
								{ status.summary.status !== 'critical' &&
									__(
										'The search works with the old index meanwhile.',
										'mb-real-estate'
									) }
							</p>
						</div>
					) }

					{ running && ! isWorking && (
						<p>
							{ running.is_background
								? __(
										'The index is being repaired in the background.',
										'mb-real-estate'
									)
								: __(
										'An unfinished rebuild was started earlier, in another window or in WP-CLI.',
										'mb-real-estate'
									) }{ ' ' }
							{ getCount( running ) }
						</p>
					) }

					<Flex justify="flex-start">
						<Button
							__next40pxDefaultSize
							variant="primary"
							isBusy={ isWorking }
							disabled={ isWorking || ! status }
							accessibleWhenDisabled
							onClick={ () => start( isForced ) }
						>
							{ isForced
								? __( 'Start over', 'mb-real-estate' )
								: __( 'Rebuild', 'mb-real-estate' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							disabled={ isWorking || isLoading }
							accessibleWhenDisabled
							onClick={ refresh }
						>
							{ __( 'Refresh', 'mb-real-estate' ) }
						</Button>
					</Flex>
				</Flex>
			</CardBody>
		</Card>
	);
};

export default IndexPage;
