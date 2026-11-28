<?php
/**
 * A route regex a path template can't express.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown while reading a route regex; the message is the problem code.
 */
final class Unsupported_Route extends RuntimeException {}
