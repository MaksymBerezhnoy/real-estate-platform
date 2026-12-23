const START_PATH = '/mbre/v1/index/rebuild';
const STEP_PATH = '/mbre/v1/index/rebuild/step';

// Steps without a new property before the rebuild counts as stalled: the server could not save its progress.
const MAX_IDLE_STEPS = 3;

/**
 * State of a rebuild, an answer of the REST API.
 *
 * @typedef {{token: string, processed: number, total: number, is_done: boolean}} Progress
 */

/**
 * Starts a rebuild of the index and continues it until the new index is in place.
 *
 * @param {(path: string, data: Object) => Promise<Progress>} send       Sends a path and data to the REST API, returns a promise of the answer.
 * @param {boolean}                                           isForced   Whether to take over from a rebuild that is still running.
 * @param {(progress: Progress) => void}                      onProgress Called with every answer.
 * @return {Promise<void>} Rejected with the first error.
 */
export async function rebuild( send, isForced, onProgress ) {
	let progress = await send( START_PATH, { force: isForced } );
	let idleSteps = 0;
	onProgress( progress );

	while ( ! progress.is_done ) {
		// One request at a time: every step waits for the answer to the last one.
		const next = await send( STEP_PATH, { token: progress.token } );
		idleSteps = next.processed > progress.processed ? 0 : idleSteps + 1;
		progress = next;
		onProgress( progress );

		if ( ! progress.is_done && idleSteps >= MAX_IDLE_STEPS ) {
			throw Object.assign( new Error( 'The rebuild does not move.' ), {
				code: 'mbre_index_rebuild_stalled',
			} );
		}
	}
}
