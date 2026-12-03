/**
 * An HTTP method as a small label.
 */

/**
 * Renders the method in capitals.
 *
 * @param props        Props.
 * @param props.method HTTP method, in any case.
 */
export default function MethodBadge( { method }: { method: string } ) {
	const name = method.toLowerCase();

	return (
		<span className={ `clavis-method clavis-method--${ name }` }>
			{ name.toUpperCase() }
		</span>
	);
}
