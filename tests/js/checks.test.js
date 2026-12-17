/**
 * Unit tests for the editor checklist helpers.
 */
import {
	buildPayload,
	reducer,
	INITIAL_STATE,
	statusText,
	summary,
} from '../../plugins/publishguard/assets/src/checks';

const state = {
	postId: 42,
	status: 'draft',
	title: 'Hello',
	content: '<!-- wp:paragraph --><p>Body</p><!-- /wp:paragraph -->',
	excerpt: '',
	author: 3,
	featuredMedia: 0,
	terms: { categories: [ 1, 7 ], tags: [] },
};

describe( 'buildPayload', () => {
	it( 'sends the edited state as a publish check', () => {
		expect( buildPayload( state ) ).toEqual( {
			post_id: 42,
			status: 'publish',
			title: 'Hello',
			content: state.content,
			excerpt: '',
			author: 3,
			featured_media: 0,
			terms: { categories: [ 1, 7 ], tags: [] },
		} );
	} );

	it( 'keeps explicit clears (empty title, no featured image, no tags)', () => {
		const payload = buildPayload( {
			...state,
			title: '',
			terms: { tags: [] },
		} );
		expect( payload.title ).toBe( '' );
		expect( payload.featured_media ).toBe( 0 );
		expect( payload.terms ).toEqual( { tags: [] } );
	} );

	it( 'checks a scheduled post as future', () => {
		expect( buildPayload( { ...state, status: 'future' } ).status ).toBe(
			'future'
		);
	} );

	it( 'drops invalid values instead of sending them', () => {
		const payload = buildPayload( {
			...state,
			title: undefined,
			author: '3',
			featuredMedia: -1,
			terms: { categories: [ 1, '2', -4, 3.5 ], bad: 'x' },
		} );
		expect( payload.title ).toBe( '' );
		expect( payload ).not.toHaveProperty( 'author' );
		expect( payload ).not.toHaveProperty( 'featured_media' );
		expect( payload.terms ).toEqual( { categories: [ 1 ] } );
	} );

	it( 'returns null without a saved post ID', () => {
		expect( buildPayload( { ...state, postId: 0 } ) ).toBeNull();
		expect( buildPayload( null ) ).toBeNull();
	} );
} );

describe( 'reducer', () => {
	it( 'only accepts the answer to the latest request', () => {
		let s = reducer( INITIAL_STATE, { type: 'START', request: 1 } );
		s = reducer( s, { type: 'START', request: 2 } );
		s = reducer( s, {
			type: 'RESULT',
			request: 1,
			result: { stale: true },
		} );
		expect( s.status ).toBe( 'loading' );
		expect( s.result ).toBeNull();

		s = reducer( s, {
			type: 'RESULT',
			request: 2,
			result: { fresh: true },
		} );
		expect( s.status ).toBe( 'ready' );
		expect( s.result ).toEqual( { fresh: true } );

		s = reducer( s, { type: 'ERROR', request: 1, error: 'late failure' } );
		expect( s.status ).toBe( 'ready' );
	} );

	it( 'ignores an older start and keeps the last result while loading', () => {
		let s = reducer( INITIAL_STATE, { type: 'START', request: 5 } );
		s = reducer( s, { type: 'RESULT', request: 5, result: { n: 1 } } );
		s = reducer( s, { type: 'START', request: 3 } );
		expect( s.request ).toBe( 5 );
		s = reducer( s, { type: 'START', request: 6 } );
		expect( s.status ).toBe( 'loading' );
		expect( s.result ).toEqual( { n: 1 } );
	} );

	it( 'reports errors for the latest request and clears on published', () => {
		let s = reducer( INITIAL_STATE, { type: 'START', request: 1 } );
		s = reducer( s, { type: 'ERROR', request: 1, error: 'Forbidden' } );
		expect( s ).toMatchObject( { status: 'error', error: 'Forbidden' } );
		s = reducer( s, { type: 'PUBLISHED' } );
		expect( s ).toMatchObject( {
			status: 'published',
			result: null,
			error: '',
		} );
	} );
} );

describe( 'text', () => {
	it( 'names every status in words', () => {
		expect( [ 'block', 'warn', 'pass', 'skip' ].map( statusText ) ).toEqual(
			[ 'Blocks publishing', 'Warning', 'Passed', 'Not applicable' ]
		);
	} );

	it( 'summarises blockers, warnings, passes and skipped checks', () => {
		expect(
			summary( { applicable: true, counts: { block: 2, warn: 1 } } )
		).toBe( '2 problems will stop publishing.' );
		expect( summary( { applicable: true, counts: { block: 1 } } ) ).toBe(
			'1 problem will stop publishing.'
		);
		expect(
			summary( { applicable: true, counts: { block: 0, warn: 1 } } )
		).toBe( 'Ready to publish, with 1 warning.' );
		expect(
			summary( { applicable: true, counts: { block: 0, warn: 0 } } )
		).toBe( 'Ready to publish: all checks passed.' );
		expect( summary( { applicable: false } ) ).toBe(
			'No PublishGuard checks apply to this post right now.'
		);
		expect( summary( null ) ).toBe( '' );
	} );
} );
