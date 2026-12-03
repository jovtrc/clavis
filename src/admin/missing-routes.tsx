/**
 * The routes that have no operations because their regex can't be an OpenAPI
 * path, so people know they exist and why they aren't listed.
 */
import { Panel, PanelBody } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

import { PATHLESS, problemMessage } from './problems';
import type { DocsIndex } from './types';

/**
 * Renders the routes left out of the list, if there are any.
 *
 * @param props       Props.
 * @param props.index The light index.
 */
export default function MissingRoutes( { index }: { index: DocsIndex } ) {
	const problems = index.problems.filter( ( problem ) =>
		PATHLESS.includes( problem.code )
	);

	if ( problems.length === 0 ) {
		return null;
	}

	return (
		<Panel className="clavis-missing">
			<PanelBody
				initialOpen={ false }
				title={ sprintf(
					/* translators: %d: a number of routes. */
					_n(
						'%d route isn’t listed: its regex can’t be an OpenAPI path',
						'%d routes aren’t listed: their regexes can’t be OpenAPI paths',
						problems.length,
						'clavis'
					),
					problems.length
				) }
			>
				<table className="widefat striped">
					<caption className="screen-reader-text">
						{ __( 'Routes that aren’t listed', 'clavis' ) }
					</caption>
					<thead>
						<tr>
							<th scope="col">{ __( 'Route', 'clavis' ) }</th>
							<th scope="col">{ __( 'Why', 'clavis' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ problems.map( ( problem ) => (
							<tr key={ problem.route }>
								<td>
									<code>{ problem.route }</code>
								</td>
								<td>{ problemMessage( problem ) }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</PanelBody>
		</Panel>
	);
}
