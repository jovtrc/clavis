/**
 * A Try it request as a cURL command. Requests that go as the signed-in user
 * use HTTP Basic with placeholders for a username and an Application
 * Password: never the cookie or the nonce.
 */
import type { PreparedRequest } from '../try-it/request';

/**
 * Text quoted for a POSIX shell.
 *
 * @param text Text.
 */
function quote( text: string ): string {
	return `'${ text.replace( /'/g, `'\\''` ) }'`;
}

/**
 * The command.
 *
 * @param request  The request, built as for a visitor.
 * @param signedIn Whether it goes as a user, with Basic auth placeholders.
 */
export function toCurl( request: PreparedRequest, signedIn: boolean ): string {
	const parts = [ 'curl' ];

	if ( request.method !== 'GET' ) {
		parts.push( `-X ${ request.method }` );
	}

	parts.push( quote( request.url ) );

	if ( signedIn ) {
		parts.push( `-u ${ quote( 'USERNAME:APPLICATION_PASSWORD' ) }` );
	}

	for ( const [ name, value ] of Object.entries( request.headers ) ) {
		parts.push( `-H ${ quote( `${ name }: ${ value }` ) }` );
	}

	if ( request.file ) {
		parts.push( `-F ${ quote( `file=@${ request.file.name }` ) }` );
	} else if ( request.body ) {
		parts.push( `--data-raw ${ quote( request.body ) }` );
	}

	return parts.join( ' \\\n  ' );
}
