/**
 * PublishGuard checklist for the block editor.
 *
 * Advisory only: it asks the server to evaluate the current, unsaved post and
 * shows the result. It never blocks saving; the check on Publish is final.
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import { Button, Spinner } from '@wordpress/components';
import {
	createReduxStore,
	register,
	useSelect,
	useDispatch,
} from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	PluginPrePublishPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useEffect, useRef, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import { store as coreStore } from '@wordpress/core-data';

import { buildPayload, reducer, statusText, summary } from './checks';

const DELAY_MS = 1200;
const PATH =
	( window.publishguardEditor && window.publishguardEditor.path ) ||
	'/publishguard/v1/preview';

const STORE = 'publishguard/checks';
const store = createReduxStore( STORE, {
	reducer,
	actions: {
		start: ( request ) => ( { type: 'START', request } ),
		result: ( request, result ) => ( { type: 'RESULT', request, result } ),
		error: ( request, error ) => ( { type: 'ERROR', request, error } ),
		published: () => ( { type: 'PUBLISHED' } ),
	},
	selectors: {
		getState: ( state ) => state,
	},
} );
register( store );

/**
 * Collect the editor state as primitives (terms serialized) so useSelect
 * only re-renders on real changes.
 *
 * @param {Function} select Registry select.
 * @return {Object} State.
 */
function collect( select ) {
	const editor = select( editorStore );
	const core = select( coreStore );
	const type = core.getPostType( editor.getCurrentPostType() );
	const terms = {};
	( ( type && type.taxonomies ) || [] ).forEach( ( slug ) => {
		const taxonomy = core.getTaxonomy( slug );
		if ( taxonomy && taxonomy.rest_base ) {
			const ids = editor.getEditedPostAttribute( taxonomy.rest_base );
			if ( Array.isArray( ids ) ) {
				terms[ taxonomy.rest_base ] = ids;
			}
		}
	} );

	return {
		postId: editor.getCurrentPostId(),
		savedStatus: editor.getCurrentPostAttribute( 'status' ),
		status: editor.getEditedPostAttribute( 'status' ),
		title: editor.getEditedPostAttribute( 'title' ),
		content: editor.getEditedPostContent(),
		excerpt: editor.getEditedPostAttribute( 'excerpt' ),
		author: editor.getEditedPostAttribute( 'author' ),
		featuredMedia: editor.getEditedPostAttribute( 'featured_media' ),
		terms: JSON.stringify( terms ),
	};
}

let counter = 0;
let controller = null;

/**
 * Ask the server; abort the previous request and drop stale answers.
 *
 * @param {Object} payload Request body.
 * @param {Object} actions Store actions.
 */
function check( payload, actions ) {
	if ( controller ) {
		controller.abort();
	}
	controller =
		typeof window.AbortController === 'function'
			? new window.AbortController()
			: null;
	counter += 1;
	const request = counter;
	actions.start( request );

	apiFetch( {
		path: PATH,
		method: 'POST',
		data: payload,
		signal: controller ? controller.signal : undefined,
	} )
		.then( ( result ) => actions.result( request, result ) )
		.catch( ( error ) => {
			if ( error && error.name === 'AbortError' ) {
				return;
			}
			actions.error(
				request,
				( error && error.message ) ||
					__( 'The checks could not be run.', 'publishguard' )
			);
		} );
}

/**
 * Always mounted: watches the editor and refreshes the checks after edits pause.
 *
 * @return {null} Nothing visible.
 */
function Runner() {
	const state = useSelect( collect, [] );
	const actions = useDispatch( STORE );
	const announced = useRef( '' );
	const result = useSelect( ( select ) => select( STORE ).getState(), [] );

	const published = state.savedStatus === 'publish';
	const payload = published
		? null
		: buildPayload( { ...state, terms: JSON.parse( state.terms ) } );
	const key = payload ? JSON.stringify( payload ) : '';

	useEffect( () => {
		if ( published ) {
			actions.published();
			return undefined;
		}
		if ( ! payload ) {
			return undefined;
		}
		const timer = setTimeout( () => check( payload, actions ), DELAY_MS );
		return () => clearTimeout( timer );
		// The key covers every field of the payload.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key, published ] );

	useEffect( () => {
		const text = result.status === 'ready' ? summary( result.result ) : '';
		if ( text && text !== announced.current ) {
			announced.current = text;
			speak( text, 'polite' );
		}
	}, [ result ] );

	return null;
}

/**
 * The checklist, shared by both panels.
 *
 * @param {Object}  props       Props.
 * @param {boolean} props.intro Show the pre-publish introduction.
 * @return {Element} Checklist.
 */
function Checklist( { intro } ) {
	const state = useSelect( ( select ) => select( STORE ).getState(), [] );
	const payload = useSelect( ( select ) => {
		const data = collect( select );
		return buildPayload( { ...data, terms: JSON.parse( data.terms ) } );
	}, [] );
	const actions = useDispatch( STORE );
	const refresh = useCallback( () => {
		if ( payload ) {
			check( payload, actions );
		}
	}, [ payload, actions ] );

	if ( state.status === 'published' ) {
		return (
			<p>
				{ __(
					'This post is already published. Checks run when a post is published or scheduled for the first time.',
					'publishguard'
				) }
			</p>
		);
	}

	const result = state.result;
	const items = ( result && result.items ) || [];

	return (
		<div className="publishguard-checklist">
			{ intro && result && result.counts && result.counts.block > 0 && (
				<p>
					<strong>
						{ __(
							'Publishing will be stopped until these problems are fixed.',
							'publishguard'
						) }
					</strong>
				</p>
			) }
			{ state.status === 'loading' && ! result && <Spinner /> }
			{ state.status === 'error' && (
				<p role="alert">
					{ __( 'The checks could not be run:', 'publishguard' ) }{ ' ' }
					{ state.error }
				</p>
			) }
			{ result && <p>{ summary( result ) }</p> }
			{ items.length > 0 && (
				<ul>
					{ items.map( ( item ) => (
						<li key={ item.rule }>
							<strong>{ statusText( item.status ) }:</strong>{ ' ' }
							{ item.label }
							{ item.message && item.status !== 'pass'
								? ` — ${ item.message }`
								: '' }
						</li>
					) ) }
				</ul>
			) }
			<Button
				variant="secondary"
				onClick={ refresh }
				isBusy={ state.status === 'loading' }
				disabled={ ! payload }
			>
				{ __( 'Check again', 'publishguard' ) }
			</Button>
			<p>
				<small>
					{ __(
						'The check when you publish is final. Saving drafts is never blocked.',
						'publishguard'
					) }
				</small>
			</p>
		</div>
	);
}

registerPlugin( 'publishguard', {
	render: () => (
		<>
			<Runner />
			<PluginDocumentSettingPanel
				name="publishguard-checks"
				title={ __( 'PublishGuard checks', 'publishguard' ) }
			>
				<Checklist intro={ false } />
			</PluginDocumentSettingPanel>
			<PluginPrePublishPanel
				title={ __( 'PublishGuard checks', 'publishguard' ) }
				initialOpen
			>
				<Checklist intro />
			</PluginPrePublishPanel>
		</>
	),
} );
