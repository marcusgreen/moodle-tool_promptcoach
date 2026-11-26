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

use core_ai\aiactions\generate_text;
use core_ai\provider;

/**
 * Finds core AI provider instances that can act as coach, student or judge.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider_finder {
    /**
     * Enabled provider instances that support and have enabled the generate_text action.
     *
     * @return provider[] keyed by provider id
     */
    public static function get_providers(): array {
        $manager = \core\di::get(\core_ai\manager::class);
        $result = [];
        foreach ($manager->get_provider_instances(['enabled' => 1]) as $provider) {
            if (!in_array(generate_text::class, $provider::get_action_list())) {
                continue;
            }
            $actionconfig = $provider->actionconfig[generate_text::class] ?? [];
            if (isset($actionconfig['enabled']) && !$actionconfig['enabled']) {
                continue;
            }
            $result[$provider->id] = $provider;
        }
        return $result;
    }

    /**
     * Get one usable provider instance.
     *
     * @param int $id provider id
     * @return provider|null null if missing, disabled or not able to generate text
     */
    public static function get_provider(int $id): ?provider {
        return self::get_providers()[$id] ?? null;
    }

    /**
     * The configured generate_text model of a provider instance, if it has one.
     *
     * @param provider $provider
     * @return string|null
     */
    public static function get_model(provider $provider): ?string {
        $model = $provider->actionconfig[generate_text::class]['settings']['model'] ?? null;
        return ($model === null || $model === '') ? null : (string) $model;
    }

    /**
     * Human readable label: instance name, model and provider plugin.
     *
     * @param provider $provider
     * @return string
     */
    public static function get_label(provider $provider): string {
        $plugin = \core\component::get_component_from_classname($provider::class);
        $model = self::get_model($provider) ?? get_string('modelunknown', 'tool_promptcoach');
        return get_string('providerlabel', 'tool_promptcoach', [
            'name' => $provider->name,
            'model' => $model,
            'plugin' => get_string('pluginname', $plugin),
        ]);
    }
}
