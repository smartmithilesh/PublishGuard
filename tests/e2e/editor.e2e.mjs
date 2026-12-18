/**
 * Browser test of the editor checklist and enforcement on the local site.
 *
 *   npm run test:e2e
 *
 * Uses the system Chromium (CHROMIUM_PATH, default /usr/bin/chromium) through
 * playwright-core; no browser is downloaded. tests/e2e/wp-helper.php creates
 * a temporary admin session and category and removes them, the posts created
 * here and any editor preferences afterwards (see that file).
 *
 * The helper supplies the test's own policy in memory (title_required and
 * categories_required at Block for posts, everything else off) and shows the
 * checklist box even if the user collapsed it, only for requests carrying this
 * run's cookie. The site's stored settings and the owner's browser are unaffected.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright-core';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..', '..' );
const php = join( root, 'scripts', 'xampp-php' );
const helper = join( root, 'tests', 'e2e', 'wp-helper.php' );
const shots =
	process.env.E2E_SCREENSHOTS || join( root, 'tests', 'e2e', 'screenshots' );
mkdirSync( shots, { recursive: true } );

let passed = 0;
let failed = 0;
let count = 0;

function ok( condition, description, detail = '' ) {
	count += 1;
	if ( condition ) {
		passed += 1;
		process.stdout.write( `ok ${ count } - ${ description }\n` );
	} else {
		failed += 1;
		process.stdout.write( `not ok ${ count } - ${ description }\n` );
		if ( detail ) {
			process.stdout.write(
				`# ${ String( detail ).split( '\n' ).join( '\n# ' ) }\n`
			);
		}
	}
}

async function step( page, name, fn ) {
	try {
		await fn();
	} catch ( error ) {
		const file = join( shots, `${ name }.png` );
		await page
			.screenshot( { path: file, fullPage: true } )
			.catch( () => {} );
		ok(
			false,
			`${ name } completed`,
			`${ error.message }\nscreenshot: ${ file }`
		);
	}
}

/**
 * Post status straight from the server (REST, edit context).
 *
 * @param {import('playwright-core').Page} page Logged-in page with wp.apiFetch.
 * @param {number}                         id   Post ID.
 * @return {Promise<string>} Status, or `error:<code>`.
 */
async function serverStatus( page, id ) {
	return page.evaluate(
		( postId ) =>
			window.wp
				.apiFetch( { path: `/wp/v2/posts/${ postId }?context=edit` } )
				.then(
					( post ) => post.status,
					( error ) => `error:${ error.code }`
				),
		id
	);
}

const env = JSON.parse(
	execFileSync( php, [ helper, 'begin' ], { encoding: 'utf8' } )
);
const browser = await chromium.launch( {
	executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium',
	headless: true,
} );

try {
	process.stdout.write(
		`# Chromium ${ browser.version() }; site ${ env.home }\n`
	);

	/* ===== Classic editor (the site's configured editor) ===== */
	const classic = await browser.newContext( {
		viewport: { width: 1400, height: 1000 },
	} );
	await classic.addCookies( env.cookies );
	const page = await classic.newPage();

	await step( page, 'classic', async () => {
		await page.goto( `${ env.admin }post-new.php`, {
			waitUntil: 'domcontentloaded',
		} );
		const box = page.locator( '#publishguard-checks' );
		await box.waitFor();
		const before = await box.innerText();
		ok(
			before.includes( 'problems will stop publishing' ) &&
				before.includes( 'Blocks publishing — Title is set' ),
			'classic: checklist meta box lists the problems on a new post, in words',
			before
		);

		// Text mode, so the content textarea can be filled directly.
		if ( await page.locator( '#content-html' ).isVisible() ) {
			await page.locator( '#content-html' ).click();
		}
		await page
			.locator( '#content' )
			.fill( 'PG E2E classic body that must survive.' );
		await page.locator( '#publish' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		await page.locator( '#publishguard-checks' ).waitFor();

		const id = Number( new URL( page.url() ).searchParams.get( 'post' ) );
		const notice = await page.locator( '.notice-error' ).allInnerTexts();
		const message = await page
			.locator( '#message' )
			.innerText()
			.catch( () => '' );
		ok(
			notice.join( ' ' ).includes( 'Not published' ) &&
				message.includes( 'draft updated' ) &&
				! message.includes( 'published.' ),
			'classic: blocked Publish shows "Not published" and "Post draft updated", no false success',
			`${ notice.join( ' | ' ) } || ${ message }`
		);
		ok(
			( await page.locator( '#content' ).inputValue() ).includes(
				'must survive'
			) && ( await serverStatus( page, id ) ) === 'draft',
			'classic: the post is saved as a draft with its content kept'
		);

		await page.locator( '#title' ).fill( 'PG E2E classic' );
		// Select by value: the checkbox ids are not stable across WordPress versions.
		await page
			.locator(
				`#categorychecklist input[name="post_category[]"][value="${ env.category.id }"]`
			)
			.check();
		await page.locator( '#publish' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
		await page.locator( '#publishguard-checks' ).waitFor();
		const published = await page
			.locator( '#message' )
			.innerText()
			.catch( () => '' );
		ok(
			published.includes( 'published' ) &&
				( await serverStatus( page, id ) ) === 'publish',
			'classic: after adding a title and a real category the post publishes',
			published
		);
		ok(
			(
				await page.locator( '#publishguard-checks' ).innerText()
			).includes( 'already published' ),
			'classic: meta box explains that published posts are not checked again'
		);
	} );

	/* ===== Preview route access over HTTP (cookie authentication) ===== */
	await step( page, 'access', async () => {
		const post = Number( new URL( page.url() ).searchParams.get( 'post' ) );
		const codes = await page.evaluate( async ( id ) => {
			const url = `${ window.wpApiSettings.root }publishguard/v1/preview`;
			const body = JSON.stringify( { post_id: id } );
			const send = ( headers ) =>
				fetch( url, {
					method: 'POST',
					credentials: 'include',
					headers: { 'Content-Type': 'application/json', ...headers },
					body,
				} ).then( ( r ) => r.status );
			return {
				noNonce: await send( {} ),
				badNonce: await send( { 'X-WP-Nonce': 'forged' } ),
				valid: await send( {
					'X-WP-Nonce': window.wpApiSettings.nonce,
				} ),
				get: await fetch( url, {
					credentials: 'include',
					headers: { 'X-WP-Nonce': window.wpApiSettings.nonce },
				} ).then( ( r ) => r.status ),
			};
		}, post );
		ok(
			401 === codes.noNonce &&
				403 === codes.badNonce &&
				200 === codes.valid &&
				404 === codes.get,
			'access: preview needs the REST nonce (none 401, forged 403, valid 200); GET is not routed (404)',
			JSON.stringify( codes )
		);
		const anonymous = await fetch(
			`${ env.home.replace( /\/$/, '' ) }/?rest_route=/publishguard/v1/preview`,
			{
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { post_id: post } ),
			}
		);
		ok(
			401 === anonymous.status,
			'access: anonymous preview request is refused (401)',
			String( anonymous.status )
		);
	} );
	await classic.close();

	/* ===== Block editor (enabled for this browser only) ===== */
	const block = await browser.newContext( {
		viewport: { width: 1400, height: 1000 },
	} );
	await block.addCookies( [ ...env.cookies, env.block_editor_cookie ] );
	const editor = await block.newPage();
	const previews = [];
	editor.on( 'request', ( request ) => {
		if (
			request.url().includes( 'publishguard%2Fv1%2Fpreview' ) ||
			request.url().includes( 'publishguard/v1/preview' )
		) {
			previews.push( Date.now() );
		}
	} );

	await step( editor, 'block', async () => {
		await editor.goto( `${ env.admin }post-new.php`, {
			waitUntil: 'domcontentloaded',
		} );
		await editor.waitForFunction(
			() =>
				window.wp &&
				window.wp.data &&
				window.wp.data.select( 'core/editor' ) &&
				window.wp.data.select( 'core/editor' ).getCurrentPostId()
		);
		// Close the welcome guide if it is shown.
		const guide = editor.getByRole( 'dialog' );
		if ( await guide.isVisible().catch( () => false ) ) {
			await editor.keyboard.press( 'Escape' );
		}
		const id = await editor.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getCurrentPostId()
		);

		// Open the post settings sidebar and the PublishGuard panel.
		await editor.evaluate( () => {
			const edit =
				window.wp.data.dispatch( 'core/edit-post' ) ||
				window.wp.data.dispatch( 'core/editor' );
			if ( edit.openGeneralSidebar ) {
				edit.openGeneralSidebar( 'edit-post/document' );
			}
		} );
		const toggle = editor.getByRole( 'button', {
			name: 'PublishGuard checks',
		} );
		await toggle.waitFor();
		if ( ( await toggle.getAttribute( 'aria-expanded' ) ) === 'false' ) {
			await toggle.click();
		}
		const panel = editor.locator( '.publishguard-checklist' ).first();
		await panel
			.getByText( 'problems will stop publishing' )
			.waitFor( { timeout: 15000 } );
		const initial = await panel.innerText();
		ok(
			initial.includes( 'Blocks publishing: Title is set' ) &&
				initial.includes( 'Blocks publishing: Categories are chosen' ),
			'block: sidebar checklist shows the blocking problems of the new post, in words',
			initial
		);

		// Typing a title updates the checklist after a pause, without saving.
		const sent = previews.length;
		const canvas = editor.frameLocator( 'iframe[name="editor-canvas"]' );
		await canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( 'PG E2E block' );
		await panel
			.getByText( 'Passed: Title is set' )
			.waitFor( { timeout: 15000 } );
		ok(
			( await panel.innerText() ).includes(
				'1 problem will stop publishing.'
			) && previews.length - sent <= 2,
			'block: the unsaved title is checked after typing pauses (debounced, not per keystroke)',
			`requests while typing: ${ previews.length - sent }`
		);

		// Keyboard: the refresh button works from the keyboard.
		const again = panel.getByRole( 'button', { name: 'Check again' } );
		const beforeKey = previews.length;
		await again.focus();
		await editor.keyboard.press( 'Enter' );
		await editor.waitForTimeout( 800 );
		ok(
			previews.length > beforeKey,
			'block: "Check again" works with the keyboard'
		);

		// Drafts are never blocked.
		await editor.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await editor.waitForFunction(
			() => ! window.wp.data.select( 'core/editor' ).isSavingPost()
		);
		ok(
			( await serverStatus( editor, id ) ) === 'draft',
			'block: saving a draft with problems is allowed'
		);

		// Publishing is refused by the server with the reasons; no false success.
		await editor
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.first()
			.click();
		const prepublish = editor.locator( '.editor-post-publish-panel' );
		await prepublish.waitFor();
		await prepublish
			.getByText(
				'Publishing will be stopped until these problems are fixed.'
			)
			.waitFor( { timeout: 15000 } );
		ok(
			true,
			'block: the pre-publish panel warns that publishing will be stopped'
		);
		await prepublish
			.getByRole( 'button', { name: 'Publish', exact: true } )
			.click();
		await editor
			.getByText( 'PublishGuard stopped publishing' )
			.first()
			.waitFor( { timeout: 15000 } );
		const status = await serverStatus( editor, id );
		const live = await editor.getByText( 'is now live' ).count();
		ok(
			status === 'draft' && live === 0,
			'block: Publish is refused with the PublishGuard reason; the post stays a draft',
			status
		);

		// Fix the category, then publish.
		await editor.keyboard.press( 'Escape' );
		await editor.evaluate(
			( term ) =>
				window.wp.data
					.dispatch( 'core/editor' )
					.editPost( { categories: [ term ] } ),
			env.category.id
		);
		await panel
			.getByText( 'Ready to publish' )
			.waitFor( { timeout: 15000 } );
		await editor.evaluate( () =>
			window.wp.data
				.dispatch( 'core/editor' )
				.editPost( { status: 'publish' } )
		);
		await editor.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await editor.waitForFunction(
			() => ! window.wp.data.select( 'core/editor' ).isSavingPost()
		);
		ok(
			( await serverStatus( editor, id ) ) === 'publish',
			'block: with a real category the post publishes'
		);
	} );
	await block.close();
} finally {
	await browser.close();
	const summary = execFileSync( php, [ helper, 'end', env.state ], {
		encoding: 'utf8',
	} );
	process.stdout.write( `# cleanup: ${ summary.trim() }\n` );
	process.stdout.write(
		`1..${ count }\n# ${ passed } passed, ${ failed } failed\n`
	);
	process.exitCode = failed > 0 || count === 0 ? 1 : 0;
}
