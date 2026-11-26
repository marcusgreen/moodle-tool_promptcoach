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

use tool_promptcoach\local\forced_question;
use tool_promptcoach\local\llm_client;

/**
 * Shared fixtures: an AIText question and two provider instances.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait fixtures {
    /**
     * Create two provider instances and an AIText question.
     *
     * @return array [question, coachid, targetid]
     */
    private function setup_fixtures(): array {
        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $qgen->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        $question = $qgen->create_question('aitext', 'editor', ['category' => $category->id]);

        $manager = \core\di::get(\core_ai\manager::class);
        $ids = [];
        foreach (['frontier', 'small'] as $model) {
            $ids[] = $manager->create_provider_instance(
                classname: '\aiprovider_openai\provider',
                name: $model,
                enabled: true,
                config: ['apikey' => 'x', 'endpoint' => 'https://example.invalid/v1/chat/completions'],
                actionconfig: [
                    \core_ai\aiactions\generate_text::class => [
                        'enabled' => true,
                        'settings' => ['model' => $model, 'endpoint' => 'https://example.invalid/v1/chat/completions'],
                    ],
                ],
            )->id;
        }
        return [$question, $ids[0], $ids[1]];
    }

    /**
     * Create a draft session on a fresh question.
     *
     * @param array $settings
     * @return \stdClass session record
     */
    private function create_session(array $settings = []): \stdClass {
        global $DB;
        [$question, $coachid, $targetid] = $this->setup_fixtures();
        $id = session_manager::create('Test', $question->id, $coachid, $targetid, null, $settings);
        return $DB->get_record('tool_promptcoach_session', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Make coach and judge calls return whatever the responder returns for the prompt.
     *
     * @param \Closure $responder fn(string $prompt): string
     */
    private function fake_llm(\Closure $responder): void {
        llm_client::$factory = function ($provider, $contextid) use ($responder) {
            $client = new class ($provider, $contextid) extends llm_client {
                /** @var \Closure Produces the reply. */
                public \Closure $responder;

                #[\Override]
                public function generate(string $prompt): string {
                    $this->lastprompttokens = 10;
                    $this->lastcompletiontokens = 5;
                    return ($this->responder)($prompt);
                }
            };
            $client->responder = $responder;
            return $client;
        };
    }

    /**
     * Make target model grading return whatever the marker returns for the full AIText prompt.
     *
     * @param \Closure $marker fn(string $prompt): string, normally AIText JSON {"feedback", "marks"}
     */
    private function fake_target(\Closure $marker): void {
        evaluator::$questionfactory = function ($question, $provider) use ($marker) {
            $class = new class extends forced_question {
                /** @var \Closure|null Produces the reply. */
                public ?\Closure $marker = null;

                #[\Override]
                public function perform_request(string $prompt, string $purpose = 'feedback'): string {
                    $this->modelused = 'fake';
                    $this->lastlatencyms = 1;
                    $this->lastprompttokens = 100;
                    $this->lastcompletiontokens = 20;
                    return ($this->marker)($prompt);
                }
            };
            $fake = $class::from($question, $provider);
            $fake->marker = $marker;
            return $fake;
        };
    }
}
