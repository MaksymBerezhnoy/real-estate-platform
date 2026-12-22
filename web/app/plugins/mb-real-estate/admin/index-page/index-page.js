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

import Numbers from './numbers';
import { getPercent } from './percent';
import { rebuild } from './rebuild';

const NOTICE_STATUS = {
	good: 'success',
	recommended: 'warning',
	critical: 'error',
};

const fetchStatus = () => apiFetch( { path: '/mbre/v1/index' } );

const send = ( path, data ) => apiFetch( { path, data, method: 'POST' } );

const getCount = ( { processed, total } ) =>
	sprintf(
		/* translators: 1: number of processed properties. 2: number of all properties. */
		__( '%1$d of %2$d properties.', 'mb-real-estate' ),
		processed,
		total
	);

const getErrorMessage = ( { code, message } ) =>
	code === 'mbre_index_rebuild_stalled'
		? __(
				'The rebuild does not move: the server cannot save its progress.',
				'mb-real-estate'
			)
		: message;

const IndexPage = () => {
	// The answer of the server, null until the first one.
	const [ status, setStatus ] = useState( null );
	// The rebuild started on this page, null when there was none.
	const [ progress, setProgress ] = useState( null );
	// The last error of a request, null when it succeeded.
	const [ error, setError ] = useState( null );

	useEffect( () => {
		fetchStatus().then( setStatus, setError );
	}, [] );

	const refresh = async () => {
		setProgress( null );
		setError( null );
		await fetchStatus().then( setStatus, setError );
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

		// Also after an error: the new index may be in place all the same. The first error stays.
		await fetchStatus().then( setStatus, ( reason ) =>
			setError( ( previous ) => previous ?? reason )
		);
	};

	// Everything below follows from the three states.
	const isWorking = progress !== null && ! progress.is_done;
	const running = progress === null ? status?.running : null;
	const isRunningElsewhere = Boolean( running ) && ! running.is_abandoned;
	// A repair in the background gives way by itself.
	const isForced = isRunningElsewhere && ! running.is_background;
	// Site Health does not compare the numbers.
	const isDifferent =
		status?.summary.status === 'good' &&
		status.is_matching === false &&
		! isWorking &&
		! isRunningElsewhere;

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

					{ ! status && ! error && <Spinner /> }

					{ isDifferent && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'The search works, but its index and the site have different numbers of properties. Rebuild the index.',
								'mb-real-estate'
							) }
						</Notice>
					) }

					{ status && ! isDifferent && (
						<Notice
							status={ NOTICE_STATUS[ status.summary.status ] }
							isDismissible={ false }
						>
							<p>
								<strong>{ status.summary.label }</strong>
							</p>
							{ status.summary.paragraphs.map( ( paragraph ) => (
								<p key={ paragraph }>{ paragraph }</p>
							) ) }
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

					{ isRunningElsewhere && (
						<p>
							{ running.is_background
								? __(
										'The index is being repaired in the background.',
										'mb-real-estate'
									)
								: __(
										'A rebuild was started in another window or in WP-CLI.',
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
							disabled={ isWorking }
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
