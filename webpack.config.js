/**
 * The @wordpress/scripts webpack config with the docs screen app as its only
 * entry. Every built JS and CSS file starts with a comment linking its sources.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const SOURCE_BANNER =
	'/*! Clavis – REST API Docs. Built from the sources at https://github.com/jovtrc/clavis/tree/trunk/src (see the readme to build them). */';

/**
 * Adds the source banner after minification, so the minifier keeps it.
 */
class SourceBannerPlugin {
	apply( compiler ) {
		const { BannerPlugin, Compilation } = compiler.webpack;

		new BannerPlugin( {
			banner: SOURCE_BANNER,
			raw: true,
			test: /\.(js|css)$/,
			stage: Compilation.PROCESS_ASSETS_STAGE_DEV_TOOLING,
		} ).apply( compiler );
	}
}

module.exports = {
	...defaultConfig,
	entry: {
		admin: './src/admin/index.tsx',
	},
	plugins: [ ...defaultConfig.plugins, new SourceBannerPlugin() ],
};
