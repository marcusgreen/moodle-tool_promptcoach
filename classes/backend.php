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

namespace tool_promptcoach;

/**
 * The AI backend new sessions use: core AI provider instances, or local_ai_manager purposes.
 *
 * With the core AI subsystem, each session picks provider instances for the coach, target and
 * judge. With local_ai_manager, as in qtype_aitext and assignfeedback_aif, requests are made for
 * a purpose and the AI manager picks the tool for the user's tenant and role, and applies its
 * quotas. The admin sets which purpose the coach, target and judge use. The target purpose
 * should be the one AIText marks with, normally feedback.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backend {
    /** @var string Core AI provider instances. */
    const CORE_AI = 'core_ai_subsystem';

    /** @var string local_ai_manager purposes. */
    const AI_MANAGER = 'local_ai_manager';

    /** @var string Default coach purpose: one prompt, one answer. */
    const DEFAULT_COACH_PURPOSE = 'singleprompt';

    /** @var string Default target purpose: the one qtype_aitext marks with. */
    const DEFAULT_TARGET_PURPOSE = 'feedback';

    /** @var \Closure|null Test hook replacing the AI manager availability check: fn(int $contextid): ?string. */
    public static ?\Closure $availability = null;

    /**
     * Whether local_ai_manager is installed.
     *
     * @return bool
     */
    public static function ai_manager_installed(): bool {
        return class_exists(\local_ai_manager\manager::class);
    }

    /**
     * The backend for new sessions. Falls back to core AI if local_ai_manager is not installed.
     *
     * @return string self::CORE_AI or self::AI_MANAGER
     */
    public static function current(): string {
        return get_config('tool_promptcoach', 'backend') === self::AI_MANAGER && self::ai_manager_installed()
            ? self::AI_MANAGER
            : self::CORE_AI;
    }

    /**
     * Whether new sessions use local_ai_manager.
     *
     * @return bool
     */
    public static function uses_ai_manager(): bool {
        return self::current() === self::AI_MANAGER;
    }

    /**
     * Whether a session uses local_ai_manager.
     *
     * @param \stdClass $session
     * @return bool
     */
    public static function session_uses_ai_manager(\stdClass $session): bool {
        return ($session->backend ?? self::CORE_AI) === self::AI_MANAGER;
    }

    /**
     * Purposes set by the admin for the coach, target and judge.
     *
     * @return array [coach, target, judge or null when the coach judges]
     */
    public static function purposes(): array {
        return [
            get_config('tool_promptcoach', 'coachpurpose') ?: self::DEFAULT_COACH_PURPOSE,
            get_config('tool_promptcoach', 'targetpurpose') ?: self::DEFAULT_TARGET_PURPOSE,
            get_config('tool_promptcoach', 'judgepurpose') ?: null,
        ];
    }

    /**
     * Installed local_ai_manager purposes, for the settings.
     *
     * @return array purpose => display name
     */
    public static function purpose_choices(): array {
        $choices = [];
        foreach (array_keys(\core_plugin_manager::instance()->get_installed_plugins('aipurpose')) as $purpose) {
            $choices[$purpose] = local\ai_manager_call::purpose_name($purpose);
        }
        return $choices;
    }

    /**
     * The AI tool instance local_ai_manager uses for a purpose for the current user.
     *
     * @param string $purpose
     * @return array|null ['id' => int, 'name' => string, 'model' => ?string], null if none is set
     */
    public static function purpose_tool(string $purpose): ?array {
        global $USER;
        if (!self::ai_manager_installed()) {
            return null;
        }
        try {
            $userinfo = new \local_ai_manager\local\userinfo($USER->id);
            $factory = \core\di::get(\local_ai_manager\local\connector_factory::class);
            $instance = $factory->get_connector_instance_by_purpose($purpose, $userinfo->get_role());
        } catch (\Throwable $e) {
            return null;
        }
        if (!$instance) {
            return null;
        }
        return [
            'id' => $instance->get_id(),
            'name' => (string) $instance->get_name(),
            'model' => $instance->get_model() ?: null,
        ];
    }

    /**
     * Why the current user cannot coach with local_ai_manager in a context, or null if they can.
     *
     * Uses the AI manager's own availability check, like assignfeedback_aif, so the message says
     * what is wrong (purpose not configured, user not confirmed, quota used up and so on). The
     * coach and target must also use different AI tools, or there is nothing to coach.
     *
     * @param int $contextid
     * @return string|null message
     */
    public static function ai_manager_problem(int $contextid): ?string {
        global $USER;
        if (self::$availability) {
            return (self::$availability)($contextid);
        }
        if (!self::ai_manager_installed()) {
            return get_string('err_noaimanager', 'tool_promptcoach');
        }
        [$coach, $target, $judge] = self::purposes();
        $purposes = array_values(array_unique(array_filter([$coach, $target, $judge])));
        $config = \local_ai_manager\ai_manager_utils::get_ai_config($USER, $contextid, null, $purposes);
        $available = \local_ai_manager\ai_manager_utils::AVAILABILITY_AVAILABLE;
        if (($config['availability']['available'] ?? null) !== $available) {
            return ($config['availability']['errormessage'] ?? '') ?: get_string('err_aimanagerunavailable', 'tool_promptcoach');
        }
        $found = [];
        foreach ($config['purposes'] as $purposeconfig) {
            if (!in_array($purposeconfig['purpose'], $purposes)) {
                continue;
            }
            if ($purposeconfig['available'] !== $available) {
                return $purposeconfig['errormessage'] ?: get_string('err_aimanagerunavailable', 'tool_promptcoach');
            }
            $found[] = $purposeconfig['purpose'];
        }
        if (array_diff($purposes, $found)) {
            return get_string('err_aimanagerunavailable', 'tool_promptcoach');
        }
        $coachtool = self::purpose_tool($coach);
        $targettool = self::purpose_tool($target);
        if ($coachtool && $targettool && $coachtool['id'] === $targettool['id']) {
            return get_string('err_samepurposetool', 'tool_promptcoach', [
                'coach' => local\ai_manager_call::purpose_name($coach),
                'target' => local\ai_manager_call::purpose_name($target),
            ]);
        }
        return null;
    }
}
