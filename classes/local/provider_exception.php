<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_promptcoach\local;

/**
 * A failed call to an AI provider, with the HTTP status and whether the session should stop.
 *
 * Fatal errors (bad API key, wrong endpoint or model, provider down) would fail every call, so the
 * loop stops and the session can be resumed after the provider is fixed. Non-fatal errors are
 * specific to one request (for example a prompt that is too long) and are stored against that case.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_exception extends \moodle_exception {
    /** @var int[] HTTP statuses caused by one request rather than by the provider set-up. */
    const REQUEST_ERRORS = [400, 413, 422];

    /**
     * Constructor.
     *
     * @param string $provider provider instance name
     * @param int $httpcode HTTP status, 0 if there was none (connection failure, unreadable reply)
     * @param string $detail what the provider or the exception said
     * @param bool $fatal whether every later call is likely to fail the same way
     * @param string|null $hint lang string id with advice, instead of the one for the HTTP status
     */
    public function __construct(
        /** @var string */
        public readonly string $provider,
        /** @var int */
        public readonly int $httpcode,
        /** @var string */
        public readonly string $detail,
        /** @var bool */
        public readonly bool $fatal,
        ?string $hint = null,
    ) {
        parent::__construct('err_provider', 'tool_promptcoach', '', [
            'provider' => $provider,
            'code' => $httpcode ?: '-',
            'detail' => $detail,
            'hint' => get_string($hint ?? self::hint($httpcode), 'tool_promptcoach'),
        ]);
    }

    /**
     * Make an exception from an HTTP status, classifying it as fatal or not.
     *
     * @param string $provider
     * @param int $httpcode
     * @param string $detail
     * @return self
     */
    public static function from_status(string $provider, int $httpcode, string $detail): self {
        return new self($provider, $httpcode, $detail, !in_array($httpcode, self::REQUEST_ERRORS));
    }

    /**
     * Language string with advice for a status.
     *
     * @param int $httpcode
     * @return string string id
     */
    private static function hint(int $httpcode): string {
        return match (true) {
            $httpcode === 401, $httpcode === 403 => 'hint_auth',
            $httpcode === 404 => 'hint_notfound',
            $httpcode === 429 => 'hint_ratelimit',
            $httpcode >= 500 => 'hint_server',
            in_array($httpcode, self::REQUEST_ERRORS) => 'hint_request',
            default => 'hint_unexpected',
        };
    }
}
