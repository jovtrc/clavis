/**
 * The e2e site runs the oldest WordPress and PHP Clavis supports, as its
 * plugin header states them: the probe plugin reports the versions from inside
 * the site.
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

/**
 * Whether a version is in a release line, such as 7.0.9 in 7.0.
 *
 * @param version Full version.
 * @param line    Release line.
 */
function inLine( version: string, line: string ): boolean {
	return version === line || version.startsWith( `${ line }.` );
}

test( 'runs on the oldest WordPress and PHP Clavis supports', async ( {
	requestUtils,
} ) => {
	const plugin = await requestUtils.rest< {
		requires_wp: string;
		requires_php: string;
	} >( { path: '/wp/v2/plugins/clavis/clavis' } );
	const site = await requestUtils.rest< { wordpress: string; php: string } >(
		{ path: '/clavis-e2e/v1/versions' }
	);

	expect(
		inLine( site.wordpress, plugin.requires_wp ),
		`WordPress ${ site.wordpress }`
	).toBe( true );
	expect( inLine( site.php, plugin.requires_php ), `PHP ${ site.php }` ).toBe(
		true
	);
} );
