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

/**
 * German strings for tool_promptcoach.
 *
 * The prompts sent to the AI models (generateprompt, importprompt, judgeprompt, refineprompt and
 * their parts) are not translated, so they fall back to English and the models get the same
 * instructions whatever the user's language.
 *
 * @package    tool_promptcoach
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['acceptcoach'] = 'Bewertungen des Coaches übernehmen';
$string['addanchor'] = 'Eigenes Beispiel hinzufügen';
$string['addanchor_desc'] = 'Eigene Beispiele sind Antworten, die Sie selbst bewerten. Sie setzen den Maßstab: Sie werden dem Coach immer gezeigt, nie den ungesehenen Fällen zugeordnet, und ihr Feedback dient als Stilbeispiel, wenn der Coach Fälle schreibt. Zum Beispiel eine Unsinnsantwort wie „asdf qwerty“ mit 0 Punkten und dem Feedback „Das ist eine sinnlose Antwort, null Punkte.“';
$string['aimanagerpurposes'] = 'Einsatzzwecke im KI-Manager';
$string['aimanagerpurposes_desc'] = 'Wird verwendet, wenn das KI-Backend local_ai_manager ist. Anfragen werden für diese Einsatzzwecke gestellt, der KI-Manager wählt das KI-Tool passend zu Mandant und Rolle der Person und wendet seine Kontingente an. Wählen Sie als Ziel den Einsatzzweck, mit dem AIText bewertet (normalerweise Feedback), und als Coach einen Einsatzzweck mit einem stärkeren Modell. Coach und Ziel müssen verschiedene KI-Tools verwenden.';
$string['aimanagerused'] = 'Diese Einsatzzwecke wurden von der Administration festgelegt. Der KI-Manager wählt die KI-Tools dafür, und seine Kontingente gelten für jede Anfrage einer Sitzung.';
$string['aiprompt'] = 'KI-Prompt';
$string['allowapply'] = 'Speichern von Prompts in Fragen erlauben';
$string['allowapply_desc'] = 'Wenn aktiviert, können Nutzer/innen, die eine Frage bearbeiten dürfen, einen abgestimmten Prompt als neue Version der Frage speichern. Die aktuelle Version bleibt erhalten. Wenn deaktiviert, ändert der Prompt Coach nie Fragen.';
$string['applied'] = 'Der Prompt wurde als neue Version der Frage gespeichert.';
$string['appliedinfo'] = 'Ein abgestimmter Prompt aus dieser Sitzung wurde als neue Fragenversion gespeichert (Frage-ID {$a}).';
$string['apply'] = 'Als neue Fragenversion speichern';
$string['assignsplits'] = 'Gruppen zuweisen ({$a} % ungesehen)';
$string['backend'] = 'KI-Backend';
$string['backend_aimanager'] = 'KI-Manager (local_ai_manager)';
$string['backend_coreai'] = 'Moodle-KI-Subsystem';
$string['backend_desc'] = 'Wohin neue Sitzungen ihre Anfragen senden. Mit dem Moodle-KI-Subsystem sind Coach, Ziel und Bewerter KI-Anbieterinstanzen. Mit dem KI-Manager sind es Einsatzzwecke des KI-Managers, wie bei AIText und KI-Feedback für Aufgaben. Bestehende Sitzungen behalten ihr Backend.';
$string['best'] = 'Beste';
$string['bestscore'] = 'Bester Wert';
$string['bestscore_help'] = 'Der Wert der besten Runde auf ungesehenen Fällen (auf gecoachten Fällen, wenn die Sitzung keine hat). In Klammern: die Änderung gegenüber dem Wert des ursprünglichen Prompts, in Prozentpunkten.';
$string['by_coach'] = 'Coach';
$string['by_human'] = 'Geprüft';
$string['by_pending'] = 'Bewertung fehlt';
$string['casecount'] = 'Zu erzeugende Antworten';
$string['casecount_help'] = 'Wie viele Antworten der Coach schreibt, verteilt auf Kategorien wie volle Punktzahl, teilweise richtig, Fehlvorstellung, themenfremd, Unsinn und Prompt-Injection.';
$string['casecounts'] = '{$a->total} ({$a->train} gecoacht, {$a->holdout} ungesehen)';
$string['casenumber'] = '#';
$string['cases'] = 'Fälle';
$string['casesaccepted'] = 'Bewertung und Feedback des Coaches wurden für {$a} Fälle übernommen.';
$string['casesaved'] = 'Fall gespeichert.';
$string['casesconfirmed_splits'] = 'Fälle bestätigt. Kein Fall war in der Gruppe der ungesehenen Fälle, daher wurden etwa {$a} % dorthin verschoben.';
$string['casescore'] = 'Fallwert';
$string['casescore_help'] = 'Wie genau die Bewertung dieses Falls durch das Zielmodell mit der erwarteten Bewertung und dem erwarteten Feedback übereinstimmt, von 0 % (keine Übereinstimmung) bis 100 % (perfekte Übereinstimmung).

Für jeden Versuch:

* Genauigkeit der Bewertung ({$a->markweight} % des Werts): 1 minus die Differenz zwischen der Bewertung des Zielmodells und der erwarteten Bewertung, als Anteil der Höchstpunktzahl.
* Übereinstimmung des Feedbacks ({$a->feedbackweight} % des Werts): das Urteil des Richters über das Feedback des Zielmodells. Gleiche Beurteilung und gleiche Kernpunkte = 1, teilweise Übereinstimmung = 0,5, Widerspruch = 0.

Die Versuche werden gemittelt. Bei Wiederholungen werden uneinheitliche Bewertungen bestraft: {$a->sdweight} × die Standardabweichung der Bewertungen (als Anteile) wird abgezogen. Ein fehlgeschlagener Versuch zählt als 0. Das Ergebnis liegt zwischen 0 % und 100 %.

Die Werte einer Runde auf gecoachten und auf ungesehenen Fällen sind die Mittelwerte ihrer Fallwerte. Die Gewichte werden in den Plugin-Einstellungen festgelegt.';
$string['casesdeleted'] = '{$a} Fälle gelöscht.';
$string['casesready'] = 'Die Fälle sind bestätigt und die Sitzung ist bereit für das Coaching.';
$string['categories'] = 'Arten von Antworten';
$string['categories_help'] = 'Die Arten von Antworten, die der Coach schreibt. Entfernen Sie die Haken bei denen, die die Frage nicht braucht, zum Beispiel lange Antworten auf eine Ein-Wort-Frage.';
$string['category'] = 'Kategorie';
$string['category_full'] = 'Volle Punktzahl';
$string['category_injection'] = 'Prompt-Injection';
$string['category_long'] = 'Lang';
$string['category_misconception'] = 'Fehlvorstellung';
$string['category_nonsense'] = 'Unsinn';
$string['category_offtopic'] = 'Themenfremd';
$string['category_partial'] = 'Teilweise';
$string['category_short'] = 'Kurz';
$string['categorylabel'] = '{$a->bank}: {$a->name} ({$a->count})';
$string['changemodels'] = 'Modelle ändern';
$string['changemodels_warning'] = 'Diese Sitzung wurde bereits gecoacht. Wenn Sie das Zielmodell oder den Richter ändern (auch den Coach, wenn er zugleich Richter ist), werden alle Runden und ihre Ergebnisse gelöscht, weil Werte verschiedener Modelle nicht vergleichbar sind. Die Fälle bleiben erhalten. Wird nur der Coach geändert, bleiben die Runden erhalten.';
$string['changeshighlighted'] = 'Aus dem Original entfernte Wörter sind links markiert, hinzugefügte Wörter rechts.';
$string['coach'] = 'Coach-Modell';
$string['coach_help'] = 'Das Frontier-Modell. Es schreibt Testantworten mit der erwarteten Bewertung und dem erwarteten Feedback, beurteilt das Feedback des Zielmodells und schreibt den Prompt um.';
$string['coachingqueued'] = 'Das Coaching wurde eingereiht. Diese Seite wird während der Ausführung aktualisiert.';
$string['coachpurpose_desc'] = 'Der Einsatzzweck, mit dem der Coach Fälle erzeugt und den Prompt umschreibt.';
$string['coachtokens'] = 'Coach-Tokens (ein / aus)';
$string['confirmandstart'] = 'Fälle bestätigen und Coaching starten';
$string['confirmapply'] = 'KI-Prompt und Bewertungsschema von Runde {$a->iteration} als neue Version der Frage „{$a->question}“ speichern? Tests, die immer die neueste Version verwenden, nutzen sie dann. Die aktuelle Version bleibt erhalten.';
$string['confirmdelete'] = 'Die Coaching-Sitzung „{$a}“ mit allen Fällen und Runden löschen?';
$string['confirmdeletecase'] = 'Den Fall „{$a}“ löschen?';
$string['confirmdeletecases'] = 'Die {$a} ausgewählten Fälle löschen?';
$string['confirmrerun'] = 'Diese Sitzung erneut ab dem ursprünglichen Prompt coachen? Alle Runden und ihre Ergebnisse werden gelöscht. Fälle, Einstellungen und Modelle bleiben erhalten.';
$string['copymarkscheme'] = 'Bewertungsschema kopieren';
$string['copyprompt'] = 'Prompt kopieren';
$string['createsession'] = 'Sitzung anlegen';
$string['defaultcoach_desc'] = 'Der Coach für Personen, die keine Modelle auswählen dürfen.';
$string['defaultjudge_desc'] = 'Der Bewerter für Personen, die keine Modelle auswählen dürfen.';
$string['defaultmodels'] = 'Standardmodelle';
$string['defaultmodels_desc'] = 'Personen ohne die Berechtigung, Modelle auszuwählen, zum Beispiel Lehrende mit der Rolle Prompt-Coach-Nutzer/in, verwenden immer diese Modelle. Solange kein Coach und kein davon verschiedenes Zielmodell festgelegt sind, können sie keine Sitzungen starten. Wählen Sie als Zielmodell das Modell, das auf dieser Website AIText-Fragen bewertet, damit die Prompts dafür optimiert werden.';
$string['defaultmodelsused'] = 'Diese Modelle wurden von der Administration festgelegt.';
$string['defaultsessionname'] = 'Coaching {$a}';
$string['defaulttarget_desc'] = 'Das Zielmodell für Personen, die keine Modelle auswählen dürfen.';
$string['editcase'] = 'Fall bearbeiten';
$string['editinplace'] = 'Klicken Sie auf eine erwartete Punktzahl oder eine Gruppe, um sie zu ändern. Eine geänderte Punktzahl gilt als von Ihnen geprüft; eine geänderte Gruppe sperrt den Fall darin.';
$string['editmark'] = 'Erwartete Punktzahl von Fall {$a} ändern';
$string['editmarkscheme'] = 'Coach darf das Bewertungsschema ändern';
$string['editmarkscheme_help'] = 'Wenn aktiviert, darf der Coach neben dem KI-Prompt auch das Bewertungsschema umschreiben. Sonst ändert sich nur der KI-Prompt.';
$string['editsettings'] = 'Einstellungen bearbeiten';
$string['editsettings_warning'] = 'Diese Sitzung wurde bereits gecoacht. Eine Änderung der Wiederholungen löscht alle Runden und ihre Ergebnisse, weil Werte mit einer anderen Anzahl an Wiederholungen nicht vergleichbar sind. Die übrigen Einstellungen behalten die Runden; wenn eine abgeschlossene Sitzung nun weiterlaufen könnte, zum Beispiel mit einem höheren Zielwert, kann sie fortgesetzt werden.';
$string['editsplit'] = 'Gruppe von Fall {$a} ändern';
$string['err_aimanager'] = 'Der KI-Manager kann nicht verwendet werden: {$a}';
$string['err_aimanagermodels'] = 'Diese Sitzung verwendet von der Administration festgelegte Einsatzzwecke des KI-Managers, daher können ihre Modelle nicht geändert werden.';
$string['err_aimanagerunavailable'] = 'Der KI-Manager ist für diese Einsatzzwecke hier nicht verfügbar.';
$string['err_anchorsplit'] = 'Eigene Beispiele sind immer gecoachte Fälle.';
$string['err_applyalready'] = 'Ein Prompt aus dieser Sitzung wurde bereits als neueste Version der Frage gespeichert. Um weiter zu coachen, starten Sie eine neue Sitzung mit dieser Version.';
$string['err_applydisabled'] = 'Das Speichern von Prompts in Fragen ist in den Einstellungen des Prompt Coach deaktiviert.';
$string['err_applynotscored'] = 'Nur eine Runde, die ohne Fehler bewertet wurde, kann gespeichert werden.';
$string['err_applyquestionchanged'] = 'Die Frage hat eine neuere Version als die in dieser Sitzung gecoachte, daher kann dieser Prompt nicht darüber gespeichert werden. Starten Sie eine neue Sitzung mit der neuesten Version.';
$string['err_applyquestiongone'] = 'Die in dieser Sitzung gecoachte Frage existiert nicht mehr.';
$string['err_applyunchanged'] = 'Dies ist der ursprüngliche Prompt mit dem ursprünglichen Bewertungsschema, das Speichern würde die Frage also nicht ändern. Wenn dies die beste Runde ist, bewertet das Zielmodell mit dem aktuellen Prompt bereits gut.';
$string['err_badjson'] = 'Das Modell hat kein gültiges JSON zurückgegeben.';
$string['err_defaultmodels'] = 'Sie können nur die von der Administration festgelegten Standardmodelle verwenden.';
$string['err_emptycase'] = 'Ein Fall braucht eine Antwort.';
$string['err_markrange'] = 'Die Bewertung muss zwischen 0 und {$a} liegen.';
$string['err_modelsbusy'] = 'Die Modelle können nicht geändert werden, während Fälle erzeugt werden oder ein Coaching eingereiht ist oder läuft.';
$string['err_noaimanager'] = 'Der KI-Manager (local_ai_manager) ist nicht installiert.';
$string['err_nocases'] = 'Fügen Sie mindestens einen Fall hinzu.';
$string['err_nocategories'] = 'Wählen Sie mindestens eine Art von Antwort.';
$string['err_nomarks'] = 'Die Antwort des Zielmodells enthielt keine Bewertung.';
$string['err_noprocessor'] = 'Der Anbieter „{$a}“ hat keinen generate_text-Prozessor.';
$string['err_nosessionaccess'] = 'Sie können diese Coaching-Sitzung nicht öffnen.';
$string['err_notaitext'] = 'Frage {$a} ist keine AIText-Frage.';
$string['err_notdraft'] = 'Die Fälle dieser Sitzung können jetzt nicht geändert werden.';
$string['err_nothingtogenerate'] = 'Wählen Sie Antworten zum Erzeugen oder Beispielantworten zum Importieren.';
$string['err_notraincases'] = 'Mindestens ein Fall muss in der Gruppe der gecoachten Fälle sein.';
$string['err_notrerunnable'] = 'Nur eine abgeschlossene Sitzung kann erneut ausgeführt werden.';
$string['err_notstartable'] = 'Diese Sitzung kann jetzt nicht gestartet werden.';
$string['err_pendingcases'] = 'Einige Fälle brauchen noch eine erwartete Bewertung. Bearbeiten Sie sie vor dem Bestätigen.';
$string['err_provider'] = 'KI-Anbieter „{$a->provider}“ ist fehlgeschlagen (HTTP {$a->code}): {$a->detail}. {$a->hint}';
$string['err_providerunavailable'] = 'Eine für diese Sitzung gewählte KI-Anbieterinstanz fehlt, ist deaktiviert oder kann keinen Text erzeugen.';
$string['err_rewriteempty'] = 'Der Coach hat einen leeren Prompt zurückgegeben.';
$string['err_rewritelostresponse'] = 'Der Coach hat den Platzhalter {{response}} aus einem Prompt im Expertenmodus entfernt.';
$string['err_rewritetoolong'] = 'Der Coach hat einen Prompt zurückgegeben, der länger als die maximale Promptlänge ist.';
$string['err_samemodel'] = 'Das Zielmodell muss eine andere Anbieterinstanz als der Coach sein.';
$string['err_samepurposetool'] = 'Der Einsatzzweck des Coaches ({$a->coach}) und der des Ziels ({$a->target}) verwenden dasselbe KI-Tool. Weisen Sie ihnen im KI-Manager verschiedene KI-Tools zu.';
$string['err_settingsbusy'] = 'Die Einstellungen können nicht geändert werden, während Fälle erzeugt werden oder das Coaching eingereiht ist oder läuft.';
$string['err_target'] = 'Der Zielwert muss größer als 0 % und höchstens 100 % sein.';
$string['err_toomanycalls'] = 'Die geschätzte Zahl der KI-Aufrufe liegt über dem Limit von {$a->max}. Entfernen Sie Fälle oder verringern Sie die Wiederholungen oder die maximalen Runden.';
$string['estimatedcalls'] = 'Geschätzte KI-Aufrufe';
$string['expected'] = 'Erwartet';
$string['expectedfeedback'] = 'Erwartetes Feedback';
$string['expectedfeedback_help'] = 'Das Feedback, das eine gute Bewerterin oder ein guter Bewerter geben würde. Das Feedback des Zielmodells wird danach beurteilt, ob es dieselbe Beurteilung und dieselben Kernpunkte enthält, nicht nach dem genauen Wortlaut.';
$string['expectedmark'] = 'Erwartete Bewertung (von {$a})';
$string['expectedmarkshort'] = 'Erwartete Bewertung';
$string['generate'] = 'Coach fragen';
$string['generatecases'] = 'Fälle mit dem Coach erzeugen';
$string['generatecases_desc'] = 'Der Coach schreibt Antworten und bewertet sie, mit Ihren eigenen Beispielen als Vorlage für den Bewertungsstil. Er kann auch die Beispielantworten der Frage bewerten. Prüfen Sie die Ergebnisse vor dem Bestätigen.';
$string['generationfailed'] = 'Der Coach konnte nicht fertig werden: {$a} Bereits geschriebene Fälle bleiben erhalten.';
$string['generationqueued'] = 'Der Coach arbeitet an den Fällen. Diese Seite wird aktualisiert, wenn er fertig ist.';
$string['groups'] = 'Gruppen';
$string['groups_desc'] = 'Wenn Sie die Fälle bestätigen und noch keiner ungesehen ist, kommen etwa {$a} % von ihnen zufällig in die Gruppe der ungesehenen Fälle. Um jetzt neu zu wählen, weisen Sie die Gruppen zu. Eigene Beispiele und gesperrte Fälle behalten ihre Gruppe.';
$string['hint_aimanager'] = 'Prüfen Sie im KI-Manager das KI-Tool für diesen Einsatzzweck, das Kontingent und ob Sie die Nutzungsbedingungen akzeptiert haben.';
$string['hint_auth'] = 'Prüfen Sie den API-Schlüssel dieser Anbieterinstanz.';
$string['hint_notfound'] = 'Prüfen Sie die Endpunkt-URL und den Modellnamen dieser Anbieterinstanz.';
$string['hint_ratelimit'] = 'Der Anbieter begrenzt die Anfragen, auch nach erneuten Versuchen. Warten Sie oder verringern Sie die Wiederholungen.';
$string['hint_request'] = 'Der Anbieter hat diese Anfrage abgelehnt, zum Beispiel weil sie zu lang ist.';
$string['hint_server'] = 'Der Anbieter hat Probleme, auch nach erneuten Versuchen. Versuchen Sie es später noch einmal.';
$string['hint_unexpected'] = 'Der Anbieter war nicht erreichbar oder hat eine unlesbare Antwort gesendet. Prüfen Sie die Endpunkt-URL, die bei OpenAI-kompatiblen Diensten normalerweise auf /chat/completions endet.';
$string['holdout'] = 'Ungesehene Fälle %';
$string['holdout_help'] = 'Anteil der Fälle, die dem Coach verborgen bleiben. Der beste Prompt wird nach seinem Wert auf diesen ungesehenen Fällen gewählt. Das schützt vor einem Prompt, der nur zu den Fällen passt, die der Coach gesehen hat. Eigene Beispiele und gesperrte Fälle behalten ihre Gruppe.';
$string['holdoutscore'] = 'Wert auf ungesehenen Fällen';
$string['holdoutscore_help'] = 'Der durchschnittliche Fallwert (0 % bis 100 %) auf den ungesehenen Fällen, die der Coach nie sieht. Er zeigt, wie gut der Prompt bei Antworten funktioniert, auf die er nicht abgestimmt wurde. Die beste Runde ist die mit dem höchsten Wert auf ungesehenen Fällen, bei Gleichstand entscheidet der Wert auf gecoachten Fällen. Das Coaching endet, wenn beide Werte den Zielwert erreichen. Bei wenigen ungesehenen Fällen kann dieser Wert zwischen Runden stark schwanken. In Klammern: die Änderung gegenüber dem Wert des ursprünglichen Prompts, in Prozentpunkten. Ein Strich bedeutet, dass es keinen Wert gibt: Die Sitzung hat keine ungesehenen Fälle oder die Runde ist fehlgeschlagen.';
$string['importsamples'] = 'Auch die {$a} Beispielantworten der Frage bewerten';
$string['intro'] = 'Der Prompt-Coach stimmt den Bewertungsprompt einer AIText-Frage so ab, dass ein kleineres, günstigeres KI-Modell so bewertet, wie Sie es erwarten.';
$string['iteration'] = 'Runde';
$string['iterationdetail'] = 'Runde {$a}';
$string['iterations'] = 'Runden';
$string['judge'] = 'Feedback-Richter';
$string['judge_help'] = 'Das Modell, das entscheidet, ob das Feedback des Zielmodells zum erwarteten Feedback passt. Ein anderes Modell als der Coach verringert das Risiko, dass der Coach seine eigenen Formulierungen bevorzugt.';
$string['judgefailed'] = 'Der Richter konnte nicht entscheiden: {$a}';
$string['judgement'] = 'Feedback-Urteil';
$string['judgepurpose_desc'] = 'Der Einsatzzweck, mit dem der Bewerter Feedback vergleicht.';
$string['judgesameascoach'] = 'Wie der Coach';
$string['locked'] = 'Gesperrt';
$string['locked_help'] = 'Gesperrte Fälle behalten ihre Gruppe, wenn die Gruppen neu zugewiesen werden.';
$string['loopsettings'] = 'Coaching-Einstellungen';
$string['markdiffers'] = 'Nicht die erwartete Punktzahl';
$string['markmatches'] = 'Die erwartete Punktzahl';
$string['markoutof'] = 'Bewertung: {$a->mark} / {$a->max}';
$string['markscheme'] = 'Bewertungsschema';
$string['markweight'] = 'Gewicht der Bewertung';
$string['markweight_desc'] = 'Gewicht (0 bis 1) des Bewertungsfehlers im Fallwert. Das restliche Gewicht entfällt darauf, wie gut das Feedback zum erwarteten Feedback passt.';
$string['maxcalls'] = 'Maximale Aufrufe pro Sitzung';
$string['maxcalls_desc'] = 'Eine Sitzung, deren geschätzte Zahl an LLM-Aufrufen darüber liegt, kann nicht gestartet werden. 0 bedeutet kein Limit.';
$string['maxiterations'] = 'Maximale Runden';
$string['maxpromptlength'] = 'Maximale Promptlänge';
$string['maxpromptlength_desc'] = 'Umformulierungen des Coaches, die länger als diese Zahl an Zeichen sind, werden abgelehnt. 0 bedeutet kein Limit.';
$string['messagecasesdone_body'] = 'Der Coach hat {$a->count} Fälle für „{$a->name}“ geschrieben. Prüfen Sie sie, bevor Sie das Coaching starten: {$a->url}';
$string['messagecasesdone_subject'] = 'Fälle bereit zur Prüfung: {$a}';
$string['messagecasesfailed_body'] = 'Der Coach konnte die Fälle für „{$a->name}“ nicht fertig schreiben: {$a->error} Bereits geschriebene Fälle bleiben erhalten: {$a->url}';
$string['messagecasesfailed_subject'] = 'Schreiben der Fälle angehalten: {$a}';
$string['messagecoachingdone_body'] = 'Das Coaching von „{$a->name}“ ist beendet ({$a->reason}). Ergebnisse prüfen: {$a->url}';
$string['messagecoachingdone_subject'] = 'Coaching beendet: {$a}';
$string['messagecoachingfailed_body'] = 'Das Coaching von „{$a->name}“ wurde angehalten: {$a->error} Beheben Sie das Problem und setzen Sie es dann fort. Bereits erledigte Arbeit bleibt erhalten: {$a->url}';
$string['messagecoachingfailed_subject'] = 'Coaching angehalten: {$a}';
$string['messageprovider:cases'] = 'Der Coach hat das Schreiben der Fälle beendet';
$string['messageprovider:coaching'] = 'Eine Prompt-Coaching-Sitzung ist beendet oder angehalten';
$string['models'] = 'Modelle';
$string['modelschanged'] = 'Modelle geändert.';
$string['modelschanged_reset'] = 'Modelle geändert. Die bisherigen Runden wurden gelöscht; starten Sie das Coaching erneut, um den Prompt mit den neuen Modellen zu bewerten.';
$string['modelunknown'] = 'Standardmodell';
$string['newmark'] = 'Neue erwartete Punktzahl von Fall {$a}';
$string['newsession'] = 'Neue Coaching-Sitzung';
$string['newsplit'] = 'Neue Gruppe von Fall {$a}';
$string['nocases'] = 'Es gibt noch keine Fälle. Fügen Sie ein eigenes Beispiel hinzu oder lassen Sie den Coach welche erzeugen.';
$string['nocasesselected'] = 'Wählen Sie zuerst Fälle aus.';
$string['nodefaultmodels'] = 'Prompt-Coaching ist noch nicht bereit: Die Administration hat noch keine Standardmodelle festgelegt. Bitten Sie sie, in den Einstellungen des Prompt Coach einen Coach und ein Zielmodell festzulegen.';
$string['noiterations'] = 'Das Coaching hat noch nicht begonnen.';
$string['nononsense'] = 'Kein Fall gehört zur Kategorie Unsinn. Fügen Sie am besten ein eigenes Beispiel wie „asdf qwerty“ mit 0 Punkten und der Kategorie Unsinn hinzu, um zu prüfen, dass das Zielmodell für sinnlose Antworten nichts vergibt.';
$string['noproviders'] = 'Prompt-Coaching braucht mindestens zwei aktivierte KI-Anbieterinstanzen, die Text erzeugen können: eine für den Coach und eine für das Zielmodell. <a href="{$a}">KI-Anbieter konfigurieren</a>.';
$string['noquestionsfound'] = 'Keine AIText-Frage hat einen Namen, der „{$a}“ enthält.';
$string['noquestionsonsite'] = 'In keiner Fragensammlung gibt es AIText-Fragen.';
$string['nosessions'] = 'Es gibt noch keine Coaching-Sitzungen.';
$string['notmarked'] = 'Nicht bewertet';
$string['notset'] = 'Nicht festgelegt';
$string['original'] = 'Original';
$string['originalprompt'] = 'Ursprünglicher Prompt';
$string['outcome'] = 'Ergebnis';
$string['outcome_best_holdout'] = 'Der beste Prompt ist Runde {$a->iteration}. Auf Fällen, die der Coach nie gesehen hat, erreicht er {$a->to}, gegenüber {$a->from} mit dem ursprünglichen Prompt. Auf den gecoachten Fällen erreicht er {$a->trainto}, gegenüber {$a->trainfrom}.';
$string['outcome_best_train'] = 'Der beste Prompt ist Runde {$a->iteration}. Auf den gecoachten Fällen erreicht er {$a->to}, gegenüber {$a->from} mit dem ursprünglichen Prompt.';
$string['outcome_exact'] = 'Das Zielmodell vergab die erwartete Punktzahl in {$a->exact} von {$a->marked} Versuchen.';
$string['outcome_exact_compare'] = 'Damit vergab das Zielmodell die erwartete Punktzahl in {$a->exact} von {$a->marked} Versuchen ({$a->origexact} von {$a->origmarked} mit dem ursprünglichen Prompt).';
$string['outcome_generous'] = 'Im Durchschnitt vergab es {$a} Punkte mehr als erwartet, bewertet also zu großzügig.';
$string['outcome_harsh'] = 'Im Durchschnitt vergab es {$a} Punkte weniger als erwartet, bewertet also zu streng.';
$string['outcome_nobetter'] = 'Keine Überarbeitung des Coaches erzielte einen besseren Wert als der ursprüngliche Prompt, es gibt also nichts zu speichern. Fügen Sie Fälle hinzu, korrigieren Sie sie oder erlauben Sie mehr Runden.';
$string['outcome_nobias'] = 'Im Durchschnitt entsprechen seine Punktzahlen den erwarteten.';
$string['outcome_originalgood'] = 'Der ursprüngliche Prompt erreicht mit diesem Zielmodell bereits den Zielwert, es gibt also nichts zu speichern.';
$string['patience'] = 'Runden ohne Verbesserung';
$string['patience_help'] = 'Das Coaching nach so vielen Runden in Folge ohne besseren Wert anhalten.';
$string['pluginname'] = 'Prompt Coach';
$string['privacy:metadata:core_ai'] = 'Prompts und Antworten werden über das KI-Subsystem an die konfigurierten KI-Anbieter gesendet.';
$string['privacy:metadata:local_ai_manager_request_log'] = 'Mit dem Backend KI-Manager protokolliert der KI-Manager jede Anfrage des Prompt Coach.';
$string['privacy:metadata:local_ai_manager_request_log:component'] = 'Die Komponente, die die Anfrage gestellt hat, tool_promptcoach.';
$string['privacy:metadata:local_ai_manager_request_log:contextid'] = 'Der Kontext der gecoachten Frage.';
$string['privacy:metadata:local_ai_manager_request_log:promptcompletion'] = 'Die Antwort des KI-Tools.';
$string['privacy:metadata:local_ai_manager_request_log:prompttext'] = 'Der an das KI-Tool gesendete Prompt.';
$string['privacy:metadata:local_ai_manager_request_log:timecreated'] = 'Wann die Anfrage gestellt wurde.';
$string['privacy:metadata:local_ai_manager_request_log:userid'] = 'Die Person, die die Anfrage gestellt hat.';
$string['privacy:metadata:session'] = 'Coaching-Sitzungen.';
$string['privacy:metadata:session:name'] = 'Name der Sitzung.';
$string['privacy:metadata:session:timecreated'] = 'Wann die Sitzung angelegt wurde.';
$string['privacy:metadata:session:usermodified'] = 'Die Person, die die Sitzung angelegt hat.';
$string['progress'] = 'Fortschritt';
$string['promptcoach:choosemodels'] = 'Coach, Zielmodell und Bewerter auswählen';
$string['promptcoach:manageall'] = 'Coaching-Sitzungen aller Personen sehen und verwalten';
$string['promptcoach:use'] = 'Prompt Coach verwenden';
$string['providerlabel'] = '{$a->name} — {$a->model} ({$a->plugin})';
$string['purposelabel'] = '{$a->purpose}: {$a->tool}';
$string['purposeusage_coach'] = 'Prompt Coach: schreibt Testantworten und formuliert den AIText-Prompt um.';
$string['purposeusage_judge'] = 'Prompt Coach: vergleicht das Feedback des Zielmodells mit dem erwarteten Feedback.';
$string['purposeusage_target'] = 'Prompt Coach: bewertet Testantworten mit dem Prompt, der gecoacht wird.';
$string['questionlabel'] = '{$a->name} ({$a->count} Beispielantworten)';
$string['questionwhere'] = '{$a->course}: {$a->category}';
$string['raisecalllimit'] = 'Aufruflimit erhöhen';
$string['rationale'] = 'Begründung des Coaches';
$string['readmore'] = 'Mehr in der Anleitung';
$string['reopencases'] = 'Fälle erneut bearbeiten';
$string['repeats'] = 'Wiederholungen';
$string['repeats_help'] = 'Wie oft das Zielmodell jeden Fall pro Runde bewertet. Mehr Wiederholungen zeigen, wie beständig das Modell ist, kosten aber mehr.';
$string['rerun'] = 'Erneut ausführen';
$string['response'] = 'Antwort';
$string['response_help'] = 'Die zu bewertende Antwort der Studierenden.';
$string['resumecoaching'] = 'Coaching fortsetzen';
$string['rewritefailed'] = 'Umformulierung fehlgeschlagen: {$a}';
$string['roledescription'] = 'Erlaubt, die Prompts von AIText-Fragen zu coachen, die man bearbeiten darf, mit den von der Administration festgelegten Standardmodellen. Zusätzlich zu einer Lehrendenrolle in einem Kurs, einem Kursbereich oder der ganzen Website zuweisen.';
$string['rolename'] = 'Prompt-Coach-Nutzer/in';
$string['sdweight'] = 'Abzug für Unbeständigkeit';
$string['sdweight_desc'] = 'Wird für jede Einheit Standardabweichung der Bewertungen des Zielmodells über die Wiederholungen vom Fallwert abgezogen.';
$string['searchquestions'] = 'Frage nach Namen suchen';
$string['selectcase'] = 'Fall {$a} auswählen';
$string['sessioncancelled'] = 'Sitzung abgebrochen.';
$string['sessiondeleted'] = 'Sitzung gelöscht.';
$string['sessionname'] = 'Sitzung';
$string['sessions'] = 'Coaching-Sitzungen';
$string['settings'] = 'Einstellungen des Prompt Coach';
$string['settingssaved'] = 'Einstellungen gespeichert.';
$string['settingssaved_reset'] = 'Einstellungen gespeichert. Die bisherigen Runden wurden gelöscht; starten Sie das Coaching erneut, um den Prompt mit den neuen Einstellungen zu bewerten.';
$string['settingssaved_resume'] = 'Einstellungen gespeichert. Das Coaching kann jetzt ab dem bisher besten Prompt fortgesetzt werden.';
$string['showallcases'] = 'Alle Fälle anzeigen';
$string['showmismatches'] = 'Nur die Fälle anzeigen, in denen das Zielmodell nicht die erwartete Punktzahl vergab ({$a})';
$string['skipped'] = 'Nicht bewertet: {$a}';
$string['source'] = 'Quelle';
$string['source_anchor'] = 'Eigenes Beispiel';
$string['source_generated'] = 'Coach';
$string['source_imported'] = 'Beispielantwort';
$string['split'] = 'Gruppe';
$string['split_help'] = 'Zu welcher Gruppe der Fall gehört. Jeder Fall wird in jeder Runde vom Zielmodell bewertet, aber die beiden Gruppen werden unterschiedlich verwendet.

* Gecoacht: wird dem Coach mit Bewertung und Feedback gezeigt, wenn er den Prompt umschreibt. Der Wert auf gecoachten Fällen zeigt, wie gut ein Prompt zu diesen Fällen passt.
* Ungesehen: wird dem Coach nie gezeigt. Die beste Runde wird nach ihrem Wert auf ungesehenen Fällen gewählt. Er zeigt, ob eine Umformulierung auch bei Antworten wirkt, die der Coach nicht gesehen hat, und nicht nur bei den Fällen, auf die sie abgestimmt wurde.

Eigene Beispiele und gesperrte Fälle behalten ihre Gruppe, wenn die Gruppen neu zugewiesen werden.';
$string['split_holdout'] = 'Ungesehen';
$string['split_train'] = 'Gecoacht';
$string['splitsassigned'] = 'Gruppen zugewiesen.';
$string['stage_generate'] = 'Antworten werden geschrieben';
$string['stage_grading'] = 'Runde {$a}: Bewertung';
$string['stage_import'] = 'Beispielantworten werden bewertet';
$string['stage_judging'] = 'Runde {$a}: Beurteilung';
$string['stage_rewriting'] = 'Runde {$a}: Umformulierung';
$string['startcoaching'] = 'Coaching starten';
$string['startfromquestionbank'] = 'Um eine neue Sitzung zu starten, öffnen Sie in der Fragensammlung das Bearbeiten-Menü einer AIText-Frage und wählen Sie „Prompt mit Prompt Coach optimieren“.';
$string['status_cancelled'] = 'Abgebrochen';
$string['status_done'] = 'Fertig';
$string['status_draft'] = 'Entwurf';
$string['status_failed'] = 'Fehlgeschlagen';
$string['status_generating'] = 'Fälle werden erzeugt';
$string['status_queued'] = 'Eingereiht';
$string['status_ready'] = 'Bereit';
$string['status_running'] = 'Läuft';
$string['step1course'] = 'Kurs';
$string['step2category'] = 'Fragenkategorie';
$string['step_cases'] = 'Fälle';
$string['step_coach'] = 'Coaching';
$string['step_review'] = 'Ergebnisse prüfen';
$string['step_save'] = 'Prompt speichern';
$string['stepdone'] = 'Erledigt';
$string['steps'] = 'Schritte';
$string['stop_failed'] = 'Angehalten: nichts konnte bewertet werden';
$string['stop_maxiterations'] = 'Bei maximalen Runden angehalten';
$string['stop_patience'] = 'Angehalten: keine weitere Verbesserung';
$string['stop_target'] = 'Zielwert erreicht';
$string['summary_cases'] = 'Zusammenfassung von {$a} Fällen';
$string['summary_exact'] = 'Erwartete Punktzahl in {$a->exact} von {$a->marked} Versuchen';
$string['summary_judge'] = 'Durchschnitt {$a->score}/{$a->max}';
$string['summary_markdiff'] = 'Durchschnittliche Abweichung vom Erwartungswert: {$a} Punkte';
$string['target'] = 'Zielwert (%)';
$string['target_help'] = 'Anhalten, wenn sowohl der Wert auf gecoachten als auch der Wert auf ungesehenen Fällen diesen Prozentsatz erreichen. 100 % bedeutet, dass jede Bewertung und jedes Feedback übereinstimmten.';
$string['targetmodel'] = 'Zielmodell';
$string['targetmodel_help'] = 'Das kleinere KI-Modell, für das der Prompt abgestimmt wird. Es bewertet jeden Fall genau wie AIText.';
$string['targetpurpose_desc'] = 'Der Einsatzzweck, mit dem das Zielmodell bewertet. Verwenden Sie den Einsatzzweck von AIText, normalerweise Feedback, damit der Prompt für das Modell optimiert wird, das Ihre Lernenden bewertet.';
$string['targetresult'] = 'Zielmodell';
$string['taskfailed'] = 'Die Sitzung wurde angehalten: {$a} Beheben Sie das Problem und setzen Sie sie dann fort. Bereits erledigte Arbeit bleibt erhalten.';
$string['taskgeneratecases'] = 'Testfälle für den Prompt Coach erzeugen';
$string['taskruncoaching'] = 'Prompt-Coaching-Sitzung ausführen';
$string['timeleft'] = 'Noch etwa {$a} Minuten';
$string['timeleft_lessthanminute'] = 'Noch weniger als eine Minute';
$string['tokensused'] = 'Verbrauchte Tokens';
$string['tokensused_value'] = '{$a->in} Eingabe, {$a->out} Ausgabe, durch Zielmodell und Coach (der Richter meldet keine Tokens)';
$string['toomanycalls_detail'] = 'Geschätzte Aufrufe: {$a->calls}, aus {$a->cases} Fällen, {$a->repeats} Wiederholungen und bis zu {$a->maxiterations} Runden.';
$string['trainscore'] = 'Wert auf gecoachten Fällen';
$string['trainscore_help'] = 'Der durchschnittliche Fallwert (0 % bis 100 %) auf den gecoachten Fällen. Der Coach sieht diese Fälle mit den erwarteten und den vom Zielmodell vergebenen Punkten und Feedbacks und schreibt den Prompt um, um sie zu verbessern. Dieser Wert zeigt also, wie gut der Prompt zu den Fällen passt, auf die er abgestimmt wurde. Er entscheidet bei Gleichstand des Werts auf ungesehenen Fällen, und das Coaching endet erst, wenn beide Werte den Zielwert erreichen. Ist der Wert auf gecoachten Fällen deutlich höher als auf ungesehenen, passt der Prompt vermutlich zu den gecoachten Fällen, aber nicht zu Antworten im Allgemeinen. Ein Strich bedeutet, dass die Runde fehlgeschlagen ist und keinen Wert hat.';
$string['tuneprompt'] = 'Prompt mit Prompt Coach optimieren';
$string['tuneprompt_desc'] = 'Öffnet sich in einem neuen Tab. Prompt Coach verwendet die zuletzt gespeicherte Version dieser Frage, speichern Sie Ihre Änderungen also vorher.';
$string['upto'] = 'Bis zu {$a}';
$string['userguide'] = 'Anleitung';
$string['viewresults'] = 'Coaching-Ergebnisse anzeigen';
$string['waitingforcron'] = 'Dies wartet seit {$a} Minuten auf den Start. Es läuft als Hintergrundaufgabe, wenn Cron läuft. Wenn es nicht bald startet, bitten Sie Ihre Administration zu prüfen, ob Cron läuft.';
$string['withselected'] = 'Mit den ausgewählten Fällen:';
