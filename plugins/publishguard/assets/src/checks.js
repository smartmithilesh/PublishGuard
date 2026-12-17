/**
 * Pure helpers for the editor checklist (unit-tested, no WordPress globals
 * except translations).
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Body of POST /publishguard/v1/preview from the editor's current state.
 *
 * @param {Object} state Editor state collected from core/editor.
 * @return {Object|null} Request body, or null when nothing should be checked.
 */
export function buildPayload( state ) {
	if ( ! state || ! Number.isInteger( state.postId ) || state.postId < 1 ) {
		return null;
	}

	const payload = {
		post_id: state.postId,
		status: 'future' === state.status ? 'future' : 'publish',
		title: typeof state.title === 'string' ? state.title : '',
		content: typeof state.content === 'string' ? state.content : '',
		excerpt: typeof state.excerpt === 'string' ? state.excerpt : '',
	};

	if ( Number.isInteger( state.author ) && state.author >= 0 ) {
		payload.author = state.author;
	}
	if ( Number.isInteger( state.featuredMedia ) && state.featuredMedia >= 0 ) {
		payload.featured_media = state.featuredMedia;
	}

	const terms = {};
	Object.entries( state.terms || {} ).forEach( ( [ base, ids ] ) => {
		if ( Array.isArray( ids ) ) {
			terms[ base ] = ids.filter(
				( id ) => Number.isInteger( id ) && id >= 0
			);
		}
	} );
	if ( Object.keys( terms ).length > 0 ) {
		payload.terms = terms;
	}

	return payload;
}

export const INITIAL_STATE = {
	status: 'idle', // idle | loading | ready | error | published
	request: 0,
	result: null,
	error: '',
};

/**
 * Reducer that ignores responses to anything but the latest request.
 *
 * @param {Object} state  State.
 * @param {Object} action Action.
 * @return {Object} New state.
 */
export function reducer( state = INITIAL_STATE, action ) {
	switch ( action.type ) {
		case 'START':
			return action.request > state.request
				? { ...state, status: 'loading', request: action.request }
				: state;
		case 'RESULT':
			return action.request === state.request
				? {
						...state,
						status: 'ready',
						result: action.result,
						error: '',
					}
				: state;
		case 'ERROR':
			return action.request === state.request
				? { ...state, status: 'error', error: action.error }
				: state;
		case 'PUBLISHED':
			return { ...state, status: 'published', result: null, error: '' };
		default:
			return state;
	}
}

/**
 * Words for an item status, so state is never shown by colour alone.
 *
 * @param {string} status block | warn | pass | skip.
 * @return {string} Label.
 */
export function statusText( status ) {
	switch ( status ) {
		case 'block':
			return __( 'Blocks publishing', 'publishguard' );
		case 'warn':
			return __( 'Warning', 'publishguard' );
		case 'pass':
			return __( 'Passed', 'publishguard' );
		default:
			return __( 'Not applicable', 'publishguard' );
	}
}

/**
 * One-sentence summary of a preview result, also announced to screen readers.
 *
 * @param {Object|null} result Preview response.
 * @return {string} Summary.
 */
export function summary( result ) {
	if ( ! result ) {
		return '';
	}
	if ( ! result.applicable ) {
		return __(
			'No PublishGuard checks apply to this post right now.',
			'publishguard'
		);
	}
	const counts = result.counts || {};
	if ( counts.block > 0 ) {
		return sprintf(
			/* translators: %d: number of problems. */
			_n(
				'%d problem will stop publishing.',
				'%d problems will stop publishing.',
				counts.block,
				'publishguard'
			),
			counts.block
		);
	}
	if ( counts.warn > 0 ) {
		return sprintf(
			/* translators: %d: number of warnings. */
			_n(
				'Ready to publish, with %d warning.',
				'Ready to publish, with %d warnings.',
				counts.warn,
				'publishguard'
			),
			counts.warn
		);
	}
	return __( 'Ready to publish: all checks passed.', 'publishguard' );
}
