<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * Calendars of the Agenda plugin (`calendar`), for the calendar widget: their events, and for the
 * administrators adding, changing and removing them.
 *
 * A calendar is known by its "En cours" command (in_progress): the widget holds a list of info
 * commands like the presence one, so it is refreshed when an event starts or ends.
 * The Agenda plugin works out the occurrences; the app never computes a repetition.
 */
class JeedomConnectCalendar {

    /** longest period of one request (days) and most occurrences in its answer */
    const MAX_DAYS = 400;
    const MAX_OCCURRENCES = 6000;
    /** what a change applies to: this occurrence, this one and the next ones, all of them */
    const SCOPES = array('one', 'next', 'all');

    /** the Agenda plugin is installed and active */
    public static function isAvailable() {
        try {
            $plugin = plugin::byId('calendar');
            return is_object($plugin) && $plugin->isActive() == 1 && class_exists('calendar');
        } catch (Throwable $e) {
            return false;
        }
    }

    /** every active calendar: id of its command, name, room */
    public static function getCalendars() {
        $res = array();
        if (!self::isAvailable()) return $res;
        foreach (eqLogic::byType('calendar', true) as $eqLogic) {
            $cmd = $eqLogic->getCmd('info', 'in_progress');
            if (!is_object($cmd)) continue;
            $room = $eqLogic->getObject();
            $res[] = array(
                'id' => strval($cmd->getId()),
                'eqId' => strval($eqLogic->getId()),
                'name' => $eqLogic->getName(),
                'room' => is_object($room) ? $room->getName() : ''
            );
        }
        return $res;
    }

    /**
     * Occurrences between two dates.
     *
     * @param array $cmdIds "En cours" commands of the calendars
     * @param string $start Y-m-d, included
     * @param string $end Y-m-d, excluded
     * @param string|null $rev the one of the previous answer: nothing else is sent when nothing changed
     * @return array {rev, start, end, available, unchanged?} and, when it changed, events (by id) and
     *               occurrences ([event id, start, end])
     */
    public static function getEvents($cmdIds, $start, $end, $rev = null) {
        $from = self::toDate($start);
        $to = self::toDate($end);
        if ($from === null || $to === null || $to <= $from) {
            throw new Exception('Période incorrecte');
        }
        $limit = (clone $from)->modify('+' . self::MAX_DAYS . ' days');
        if ($to > $limit) $to = $limit;

        $res = array('start' => $from->format('Y-m-d'), 'end' => $to->format('Y-m-d'), 'available' => self::isAvailable());
        if (!$res['available']) {
            return array_merge($res, array('rev' => '', 'events' => new stdClass(), 'occurrences' => array()));
        }
        $res['rev'] = self::getRevision();
        if ($rev !== null && $rev === $res['rev']) {
            return array_merge($res, array('unchanged' => true));
        }

        $calendars = self::byCmdIds($cmdIds);
        $key = 'JeedomConnect::calendar::' . md5(implode(',', array_keys($calendars)) . '|' . $res['start'] . '|' . $res['end']);
        $cached = cache::byKey($key)->getValue(null);
        if (is_array($cached) && ($cached['rev'] ?? '') === $res['rev']) {
            $found = $cached;
        } else {
            $found = self::findOccurrences($calendars, $from, $to);
            cache::set($key, array_merge($found, array('rev' => $res['rev'])), 86400);
        }
        return array_merge($res, array(
            // an empty PHP array would be sent as a list
            'events' => count($found['events']) > 0 ? $found['events'] : new stdClass(),
            'occurrences' => $found['occurrences']
        ));
    }

    /** the event in progress or the next one within a week, in one line, for the car and the Device Controls */
    public static function getNextText($widget) {
        try {
            if (!self::isAvailable()) return '';
            $now = new DateTime();
            $cmdIds = array_column(is_array($widget['calendars'] ?? null) ? $widget['calendars'] : array(), 'id');
            $answer = self::getEvents($cmdIds, $now->format('Y-m-d'), (clone $now)->modify('+8 days')->format('Y-m-d'));
        } catch (Throwable $e) {
            JCLog::warning('Calendar widget: ' . $e->getMessage());
            return '';
        }
        $events = (array) $answer['events'];
        $time = $now->format('Y-m-d H:i:s');
        $today = $now->format('Y-m-d');
        $best = null;
        foreach ($answer['occurrences'] as $occurrence) {
            list($id, $start, $end) = $occurrence;
            if ($end <= $time || !empty($events[$id]['hidden'])) continue;
            // same order as the app (upcoming in entities/calendar.ts): the day, then an appointment before
            // a whole day, and that one before holidays already started
            $long = self::isLong($start, $end);
            $rank = array(max(substr($start, 0, 10), $today), !$long ? 0 : (substr($start, 0, 10) < $today ? 2 : 1), $start);
            if ($best === null || $rank < $best['rank']) $best = array('rank' => $rank, 'title' => $events[$id]['title'], 'start' => $start, 'end' => $end);
        }
        if ($best === null) return 'Rien de prévu';
        return $best['title'] . ' · ' . self::whenText($best['start'], $best['end'], $now);
    }

    private static function whenText($start, $end, $now) {
        $allDay = substr($start, 11, 5) == '00:00' && substr($end, 11, 5) == '23:59';
        if ($start <= $now->format('Y-m-d H:i:s')) {
            if (!self::isLong($start, $end)) return "jusqu'à " . substr($end, 11, 5);
            return substr($end, 0, 10) == $now->format('Y-m-d') ? "aujourd'hui" : "jusqu'au " . date('d/m', strtotime($end));
        }
        $days = array('dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi');
        $date = substr($start, 0, 10);
        $day = $date == $now->format('Y-m-d') ? "aujourd'hui"
            : ($date == (clone $now)->modify('+1 day')->format('Y-m-d') ? 'demain' : $days[intval(date('w', strtotime($start)))]);
        return $allDay ? $day : $day . ' ' . substr($start, 11, 5);
    }

    private static function isLong($start, $end) {
        return (substr($start, 11, 5) == '00:00' && substr($end, 11, 5) == '23:59') || strtotime($end) - strtotime($start) >= 86400;
    }

    private static function toDate($text) {
        $date = DateTime::createFromFormat('!Y-m-d', strval($text));
        return $date === false ? null : $date;
    }

    /** changes with any event of any calendar (an event may take its dates from another calendar) */
    private static function getRevision() {
        $row = DB::Prepare(
            // without the flag saying that the event is running
            'SELECT COUNT(*) AS nb, COALESCE(SUM(CRC32(CONCAT_WS("|", id, eqLogic_id,
                REPLACE(REPLACE(cmd_param, \'"in_progress":1\', \'\'), \'"in_progress":0\', \'\'),
                startDate, endDate, `repeat`, COALESCE(until, "")))), 0) AS crc
            FROM calendar_event',
            array(),
            DB::FETCH_TYPE_ROW
        );
        // the national days of the current year
        return $row['nb'] . '-' . $row['crc'] . '-' . date('Y');
    }

    /** calendars by id of their command, the other commands dropped */
    private static function byCmdIds($cmdIds) {
        $res = array();
        foreach (is_array($cmdIds) ? $cmdIds : array() as $id) {
            $cmd = cmd::byId(intval($id));
            if (!is_object($cmd) || $cmd->getEqType() != 'calendar') continue;
            $eqLogic = $cmd->getEqLogic();
            if (is_object($eqLogic) && $eqLogic->getIsEnable() == 1) $res[strval($cmd->getId())] = $eqLogic;
        }
        return $res;
    }

    private static function findOccurrences($calendars, $from, $to) {
        $start = $from->format('Y-m-d 00:00:00');
        $end = $to->format('Y-m-d 00:00:00');
        $events = array();
        $occurrences = array();
        foreach ($calendars as $cmdId => $eqLogic) {
            foreach (calendar_event::getEventsByEqLogic($eqLogic->getId(), $start, $end) as $event) {
                $id = strval($event->getId());
                try {
                    $found = $event->calculOccurrence($start, $end);
                } catch (Throwable $e) {
                    JCLog::warning('Calendar event ' . $id . ': ' . $e->getMessage());
                    continue;
                }
                foreach ($found as $occurrence) {
                    // the dates added to an event come whatever the period asked
                    if ($occurrence['start'] >= $end || $occurrence['end'] <= $start) continue;
                    $occurrences[] = array($id, $occurrence['start'], $occurrence['end']);
                    if (!isset($events[$id])) $events[$id] = self::describe($event, $cmdId);
                }
            }
        }
        usort($occurrences, function ($a, $b) {
            return strcmp($a[1], $b[1]);
        });
        if (count($occurrences) > self::MAX_OCCURRENCES) {
            JCLog::warning('Calendar widget: ' . count($occurrences) . ' occurrences from ' . $start . ' to ' . $end . ', only ' . self::MAX_OCCURRENCES . ' sent');
            $occurrences = array_slice($occurrences, 0, self::MAX_OCCURRENCES);
        }
        return array('events' => $events, 'occurrences' => $occurrences);
    }

    /** what doesn't depend on the occurrence */
    private static function describe($event, $cmdId) {
        $title = self::plain($event->getCmd_param('eventName')) ?: self::plain($event->getCmd_param('name'));
        $color = $event->getCmd_param('transparent', 0) == 1 ? '' : strval($event->getCmd_param('color', ''));
        $res = array(
            'calendar' => strval($cmdId),
            'title' => self::plain(jeedom::toHumanReadable($title)),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : null,
            'location' => self::plain($event->getCmd_param('location')),
            'notes' => self::plain($event->getCmd_param('note')),
            // "Ne pas afficher dans le dashboard": only on the calendar page
            'hidden' => $event->getCmd_param('noDisplayOnDashboard', 0) == 1,
            'repeat' => self::describeRepeat($event),
            // dates added one by one, or taken from another calendar
            'more' => $event->getRepeat('includeDate') != '' || $event->getRepeat('includeDateFromCalendar') != '',
            'onStart' => self::describeActions($event->getCmd_param('start')),
            'onEnd' => self::describeActions($event->getCmd_param('end'))
        );
        return array_filter($res, function ($value) {
            return $value !== null && $value !== '' && $value !== false && $value !== array();
        });
    }

    /** in figures: the app says it in its own language */
    private static function describeRepeat($event) {
        $repeat = $event->getRepeat();
        if (!is_array($repeat) || ($repeat['enable'] ?? 0) != 1) return null;
        $res = array();
        if (($repeat['mode'] ?? '') == 'advance') {
            $res['at'] = $repeat['positionAt'] ?? '';
            $res['day'] = $repeat['day'] ?? '';
        } else {
            $res['every'] = max(1, intval($repeat['freq'] ?? 1));
            $res['unit'] = $repeat['unite'] ?? 'days';
            // excludeDay: 1 = the day is kept (Monday = 1)
            $days = array();
            foreach (is_array($repeat['excludeDay'] ?? null) ? $repeat['excludeDay'] : array() as $day => $kept) {
                if ($kept == 1 && $day >= 1 && $day <= 7) $days[] = intval($day);
            }
            sort($days);
            if (count($days) > 0 && count($days) < 7) $res['days'] = $days;
        }
        if (!in_array($repeat['nationalDay'] ?? 'all', array('', 'all'))) $res['only'] = $repeat['nationalDay'];
        $until = strval($event->getUntil());
        if ($until !== '' && substr($until, 0, 4) !== '0000') {
            // the last day it may take place: an event at 09:00 repeated until the 8th at 00:00 stops the 7th
            $last = substr($until, 0, 10);
            if (substr($until, 11, 8) <= substr($event->getStartDate(), 11, 8)) $last = self::addDays($last, -1);
            $res['until'] = $last;
        }
        return $res;
    }

    /** names of the actions run at the start or the end of an event */
    private static function describeActions($actions) {
        $res = array();
        foreach (is_array($actions) ? $actions : array() as $action) {
            $options = is_array($action['options'] ?? null) ? $action['options'] : array();
            if (isset($options['enable']) && $options['enable'] == 0) continue;
            $name = trim(strval($action['cmd'] ?? ''));
            if ($name === '') continue;
            if ($name == 'scenario') {
                $scenario = scenario::byId($options['scenario_id'] ?? 0);
                $res[] = array('kind' => 'scenario', 'name' => is_object($scenario) ? $scenario->getName() : '', 'do' => strval($options['action'] ?? 'start'));
                continue;
            }
            if (preg_match('/^#(\d+)#$/', $name, $match)) {
                $cmd = cmd::byId($match[1]);
                if (!is_object($cmd)) continue;
                $eqLogic = $cmd->getEqLogic();
                $room = is_object($eqLogic) ? $eqLogic->getObject() : null;
                $parts = array(is_object($room) ? $room->getName() : '', is_object($eqLogic) ? $eqLogic->getName() : '', $cmd->getName());
                $item = array('name' => implode(' · ', array_filter($parts, 'strlen')));
                // slider, list, colour, message
                foreach (array('slider', 'select', 'color', 'message') as $key) {
                    $value = self::plain($options[$key] ?? '');
                    if ($value === '') continue;
                    $item['value'] = mb_substr(self::plain(jeedom::toHumanReadable($value)), 0, 200);
                    break;
                }
                $res[] = $item;
                continue;
            }
            // keyword of the core (variable, wait, message...)
            $res[] = array('kind' => 'keyword', 'name' => $name);
        }
        return $res;
    }

    /** texts are typed in a rich field or encoded by the imports */
    private static function plain($text) {
        if (!is_string($text) && !is_numeric($text)) return '';
        $text = preg_replace('/<br\s*\/?>|<\/p>|<\/div>/i', "\n", strval($text));
        return trim(html_entity_decode(strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    // --- changes --------------------------------------------------------------------------------------

    /**
     * Only for the administrators: the one signed in on the phone, else the user of the equipment
     *
     * @param JeedomConnect $eqLogic
     */
    public static function assertCanEdit($eqLogic, $userHash) {
        $user = is_string($userHash) && $userHash !== '' ? user::byHash($userHash) : null;
        if (!is_object($user)) $user = $eqLogic->getAppUser();
        if (!is_object($user) || $user->getEnable() != 1 || $user->getProfils() != 'admin') {
            throw new Exception(__('Seul un administrateur peut modifier les agendas', __FILE__));
        }
        if (!self::isAvailable()) throw new Exception(__("Le plugin Agenda n'est pas actif", __FILE__));
    }

    /**
     * SAVE_CALENDAR_EVENT / REMOVE_CALENDAR_EVENT: what prevents it goes in the answer, shown in the
     * form (an exception would be a message over the page).
     *
     * @return array {id} or {error}
     */
    public static function change($eqLogic, $method, $param) {
        try {
            self::assertCanEdit($eqLogic, $param['userHash'] ?? null);
            if ($method == 'SAVE_CALENDAR_EVENT') return array('id' => self::saveEvent($param));
            self::removeEvent($param);
            return array('id' => strval($param['id'] ?? ''));
        } catch (Throwable $e) {
            JCLog::warning('Calendar widget, ' . $method . ': ' . $e->getMessage());
            return array('error' => $e->getMessage());
        }
    }

    /**
     * Adds an event, or changes one.
     *
     * @param array $param calendar ("En cours" command), title, start, end (Y-m-d H:i), location?, notes?, color?,
     *              repeat? (same format as the one sent; null: none, absent: unchanged),
     *              and to change an event: id, scope (see SCOPES), occurrence (start of the one opened)
     * @return string id of the event
     */
    public static function saveEvent($param) {
        $calendars = self::byCmdIds(array($param['calendar'] ?? 0));
        if (count($calendars) == 0) throw new Exception(__('Agenda introuvable', __FILE__));
        $calendar = reset($calendars);
        $data = array(
            'title' => trim(mb_substr(strval($param['title'] ?? ''), 0, 200)),
            'start' => self::toTime($param['start'] ?? ''),
            'end' => self::toTime($param['end'] ?? ''),
            'location' => trim(mb_substr(strval($param['location'] ?? ''), 0, 500)),
            'notes' => trim(mb_substr(strval($param['notes'] ?? ''), 0, 5000)),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', strval($param['color'] ?? '')) ? strtolower($param['color']) : null
        );
        if ($data['title'] === '') throw new Exception(__("Le nom de l'événement est vide", __FILE__));
        if ($data['start'] === null || $data['end'] === null || $data['end'] <= $data['start']) {
            throw new Exception(__("La fin de l'événement doit être après son début", __FILE__));
        }
        // the Agenda plugin ends each occurrence of this repetition on its first day
        if (!empty($param['repeat']['at']) && self::daysBetween($data['start'], $data['end']) > 0) {
            throw new Exception(__("Un événement qui se termine un autre jour ne peut pas se répéter un jour précis du mois", __FILE__));
        }
        // an absent repetition is not the same as none
        if (array_key_exists('repeat', $param)) $data['repeat'] = is_array($param['repeat']) ? $param['repeat'] : null;

        if (empty($param['id'])) {
            $event = new calendar_event();
            foreach (array('name' => '', 'icon' => '', 'color' => '#2980b9', 'text_color' => '#ffffff', 'transparent' => 0,
                'noDisplayOnDashboard' => 0, 'start' => array(), 'end' => array(), 'in_progress' => 0) as $key => $value) {
                $event->setCmd_param($key, $value);
            }
            self::applyRepeat($event, null);
            self::apply($event, $calendar, $data);
            $event->setStartDate($data['start']);
            $event->setEndDate($data['end']);
            $event->save();
            $calendar->refreshWidget();
            return strval($event->getId());
        }

        list($event, $scope, $occurrence) = self::getOccurrence($param);
        $previous = $event->getEqLogic();
        if ($scope == 'all') {
            // the occurrence opened is not always the first one: the whole series moves as much
            $shift = $occurrence === null ? 0 : self::daysBetween($occurrence, $data['start']);
            $first = $occurrence === null ? $data['start'] : self::addDays(substr($event->getStartDate(), 0, 10), $shift) . substr($data['start'], 10);
            $last = self::addDays(substr($first, 0, 10), self::daysBetween($data['start'], $data['end'])) . substr($data['end'], 10);
            self::apply($event, $calendar, $data);
            if ($shift != 0) self::shiftDates($event, $shift);
            $event->setStartDate($first);
            $event->setEndDate($last);
            $event->save();
            $saved = $event;
        } else {
            // the occurrence (and the next ones) become an event of their own, with the same actions
            $saved = clone $event;
            $saved->setId('');
            $day = substr($occurrence, 0, 10);
            if ($scope == 'one') {
                foreach (array('includeDate', 'excludeDate', 'includeDateFromCalendar', 'excludeDateFromCalendar') as $key) $saved->setRepeat($key, '');
                self::applyRepeat($saved, null);
                self::removeOccurrence($event, $occurrence);
            } else {
                self::keepDates($saved, function ($date) use ($day) { return $date >= $day; });
                self::cutBefore($event, $day);
            }
            self::assertRemoved($event, $scope, $occurrence);
            self::apply($saved, $calendar, $data);
            if ($scope == 'next' && ($shift = self::daysBetween($occurrence, $data['start'])) != 0) self::shiftDates($saved, $shift);
            $saved->setStartDate($data['start']);
            $saved->setEndDate($data['end']);
            // in progress: it goes on in the new event, the start actions are not run again
            $running = $event->getCmd_param('in_progress', 0) == 1 && $occurrence <= date('Y-m-d H:i:s');
            $saved->setCmd_param('in_progress', $running ? 1 : 0);
            if ($running) $event->setCmd_param('in_progress', 0);
            $saved->save();
            $event->save();
        }
        if (is_object($previous) && $previous->getId() != $calendar->getId()) self::refreshProgress($previous);
        $calendar->refreshWidget();
        return strval($saved->getId());
    }

    /**
     * @param array $param id, scope, occurrence (see saveEvent)
     */
    public static function removeEvent($param) {
        list($event, $scope, $occurrence) = self::getOccurrence($param);
        $calendar = $event->getEqLogic();
        if ($scope == 'all') {
            $event->remove();
        } else {
            if ($scope == 'one') self::removeOccurrence($event, $occurrence);
            else self::cutBefore($event, substr($occurrence, 0, 10));
            self::assertRemoved($event, $scope, $occurrence);
            $event->save();
        }
        if (is_object($calendar)) $calendar->refreshWidget();
    }

    /**
     * The event of a request, and what is really to be changed: its only occurrence is the whole event
     *
     * @return array [event, scope, start of the occurrence]
     */
    private static function getOccurrence($param) {
        $event = calendar_event::byId(intval($param['id'] ?? 0));
        if (!is_object($event) || !is_object($event->getEqLogic())) throw new Exception(__("Cet événement n'existe plus", __FILE__));
        $scope = in_array($param['scope'] ?? '', self::SCOPES, true) ? $param['scope'] : 'all';
        $start = self::toTime($param['occurrence'] ?? '');
        if ($start === null) {
            if ($scope != 'all') throw new Exception(__('Date incorrecte', __FILE__));
            return array($event, $scope, null);
        }
        $day = substr($start, 0, 10);
        $found = false;
        foreach ($event->calculOccurrence($day . ' 00:00:00', self::addDays($day, 1) . ' 00:00:00') as $occurrence) {
            if ($occurrence['start'] == $start) $found = true;
        }
        // changed in Jeedom since it was shown
        if (!$found) throw new Exception(__("Cet événement a changé, rouvrez l'agenda", __FILE__));
        if ($scope == 'all') return array($event, $scope, $start);

        if ($event->getRepeat('enable') != 1 && count(self::dates($event->getRepeat('includeDate'))) == 0 && $event->getRepeat('includeDateFromCalendar') == '') {
            return array($event, 'all', $start);
        }
        if ($scope == 'next') {
            $before = false;
            foreach ($event->calculOccurrence(min($event->getStartDate(), self::addDays($day, -3700) . ' 00:00:00'), $day . ' 00:00:00') as $occurrence) {
                if (substr($occurrence['start'], 0, 10) < $day) {
                    $before = true;
                    break;
                }
            }
            if (!$before) $scope = 'all';
        } else if (in_array($event->getRepeat('unite'), array('minutes', 'hours')) && $event->getRepeat('enable') == 1 && $event->getRepeat('mode') != 'advance') {
            // the Agenda plugin removes whole days
            throw new Exception(__('Un événement répété dans la journée ne se modifie pas une fois à la fois', __FILE__));
        }
        return array($event, $scope, $start);
    }

    private static function removeOccurrence($event, $start) {
        $day = substr($start, 0, 10);
        self::keepDates($event, function ($date) use ($day) { return $date != $day; }, array('includeDate'));
        if ($event->getRepeat('enable') == 1) {
            $event->setRepeat('excludeDate', trim($event->getRepeat('excludeDate') . ',' . $day, ','));
        } else if (substr($event->getStartDate(), 0, 10) == $day) {
            // the date of the event itself: the first of the added ones takes its place
            $dates = self::dates($event->getRepeat('includeDate'));
            if (count($dates) == 0) return;
            $first = min($dates);
            $length = self::daysBetween($event->getStartDate(), $event->getEndDate());
            self::keepDates($event, function ($date) use ($first) { return $date != $first; }, array('includeDate'));
            $event->setStartDate($first . substr($event->getStartDate(), 10));
            $event->setEndDate(self::addDays($first, $length) . substr($event->getEndDate(), 10));
        }
    }

    /** ends a repetition the day before */
    private static function cutBefore($event, $day) {
        self::keepDates($event, function ($date) use ($day) { return $date < $day; });
        if ($event->getRepeat('enable') == 1) $event->setUntil($day . ' 00:00:00');
    }

    /** the dates taken from another calendar can't be removed here: nothing is saved then */
    private static function assertRemoved($event, $scope, $start) {
        $day = substr($start, 0, 10);
        foreach ($event->calculOccurrence($day . ' 00:00:00', self::addDays($day, $scope == 'one' ? 1 : 400) . ' 00:00:00') as $occurrence) {
            $date = substr($occurrence['start'], 0, 10);
            if ($scope == 'one' ? $date == $day : $date >= $day) {
                throw new Exception(__("Les dates de cet événement viennent d'un autre agenda : modifiez-le dans Jeedom", __FILE__));
            }
        }
    }

    private static function apply($event, $calendar, $data) {
        $event->setEqLogic_id($calendar->getId());
        // texts are sent as they were read: an unchanged one keeps its formatting and its commands
        $title = self::plain($event->getCmd_param('eventName')) ?: self::plain($event->getCmd_param('name'));
        if ($data['title'] !== self::plain(jeedom::toHumanReadable($title)) || $event->getCmd_param('eventName') == '') {
            $event->setCmd_param('eventName', jeedom::fromHumanReadable(self::storable($data['title'])));
        }
        foreach (array('location' => 'location', 'notes' => 'note') as $key => $name) {
            if ($data[$key] !== self::plain($event->getCmd_param($name))) $event->setCmd_param($name, self::storable($data[$key]));
        }
        if ($data['color'] !== null && ($data['color'] !== strtolower($event->getCmd_param('color')) || $event->getCmd_param('transparent', 0) == 1)) {
            list($r, $g, $b) = sscanf($data['color'], '#%02x%02x%02x');
            $event->setCmd_param('color', $data['color']);
            $event->setCmd_param('text_color', (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#000000' : '#ffffff');
            $event->setCmd_param('transparent', 0);
        }
        if (array_key_exists('repeat', $data)) {
            if ($data['repeat'] === null) {
                foreach (array('includeDate', 'excludeDate', 'includeDateFromCalendar', 'excludeDateFromCalendar') as $key) $event->setRepeat($key, '');
            }
            self::applyRepeat($event, $data['repeat']);
        }
    }

    /** the format of describeRepeat, in the one of the Agenda plugin */
    private static function applyRepeat($event, $repeat) {
        $days = array();
        $kept = is_array($repeat['days'] ?? null) ? array_map('intval', $repeat['days']) : array();
        for ($day = 1; $day <= 7; $day++) $days[$day] = count($kept) == 0 || in_array($day, $kept) ? 1 : 0;
        $event->setRepeat('excludeDay', $days);
        if ($repeat === null) {
            $event->setRepeat('enable', 0);
            return;
        }
        $names = array('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday');
        $advance = in_array($repeat['at'] ?? '', array('first', 'second', 'third', 'fourth', 'last'), true) && in_array($repeat['day'] ?? '', $names, true);
        $only = $repeat['only'] ?? 'all';
        $event->setRepeat('enable', 1);
        $event->setRepeat('mode', $advance ? 'advance' : 'simple');
        $event->setRepeat('positionAt', $advance ? $repeat['at'] : 'first');
        $event->setRepeat('day', $advance ? $repeat['day'] : 'monday');
        $event->setRepeat('freq', $advance ? 1 : min(999, max(1, intval($repeat['every'] ?? 1))));
        $event->setRepeat('unite', !$advance && in_array($repeat['unit'] ?? '', array('minutes', 'hours', 'days', 'month', 'years'), true) ? $repeat['unit'] : 'days');
        $event->setRepeat('nationalDay', in_array($only, array('exeptNationalDay', 'onlyNationalDay', 'onlyEven', 'onlyOdd'), true) ? $only : 'all');
        $until = self::toDate($repeat['until'] ?? '');
        $event->setUntil($until === null ? null : $until->format('Y-m-d') . ' 23:59:59');
    }

    /** the added and removed dates of an event ("2026-12-25,2027-01-02:2027-01-08") that satisfy $test */
    private static function keepDates($event, $test, $keys = array('includeDate', 'excludeDate')) {
        foreach ($keys as $key) {
            $text = strval($event->getRepeat($key));
            if ($text === '') continue;
            $dates = self::dates($text);
            $kept = array_values(array_filter($dates, $test));
            if (count($kept) != count($dates)) $event->setRepeat($key, implode(',', $kept));
        }
    }

    /** the series moves: its removed dates too, except the ones of an event of every day and the periods */
    private static function shiftDates($event, $shift) {
        if ($event->getRepeat('enable') == 1 && $event->getRepeat('mode') != 'advance' && $event->getRepeat('unite') == 'days' && $event->getRepeat('freq') == 1) return;
        foreach (array('includeDate', 'excludeDate') as $key) {
            $dates = array_filter(array_map('trim', explode(',', strval($event->getRepeat($key)))), 'strlen');
            if (count($dates) == 0) continue;
            $event->setRepeat($key, implode(',', array_map(function ($date) use ($shift) {
                return strpos($date, ':') !== false ? $date : self::addDays(date('Y-m-d', strtotime($date)), $shift);
            }, $dates)));
        }
    }

    private static function dates($text) {
        $res = array();
        foreach (explode(',', strval($text)) as $date) {
            $limits = array_map('trim', explode(':', $date));
            if ($limits[0] === '' || strtotime($limits[0]) === false) continue;
            $day = date('Y-m-d', strtotime($limits[0]));
            $last = count($limits) == 2 && strtotime($limits[1]) !== false ? date('Y-m-d', strtotime($limits[1])) : $day;
            for ($i = 0; $day <= $last && $i < 1000; $i++, $day = self::addDays($day, 1)) $res[] = $day;
        }
        return array_values(array_unique($res));
    }

    private static function refreshProgress($calendar) {
        $cmd = $calendar->getCmd('info', 'in_progress');
        if (is_object($cmd)) $cmd->event($cmd->execute());
        $calendar->refreshWidget();
    }

    /** the table of the Agenda plugin refuses the emojis: written like in a web page, read back by plain() */
    private static function storable($text) {
        return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($match) {
            return '&#' . mb_ord($match[0], 'UTF-8') . ';';
        }, $text);
    }

    private static function addDays($day, $count) {
        return (new DateTime($day))->modify(($count < 0 ? '-' : '+') . abs($count) . ' days')->format('Y-m-d');
    }

    private static function daysBetween($from, $to) {
        return intval((new DateTime(substr($from, 0, 10)))->diff(new DateTime(substr($to, 0, 10)))->format('%r%a'));
    }

    /** "2026-12-25 14:00" or with its seconds */
    private static function toTime($text) {
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d) ([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', strval($text), $match)) return null;
        if (!checkdate(intval($match[2]), intval($match[3]), intval($match[1]))) return null;
        return substr($text, 0, 16) . ($match[6] ?? ':00');
    }
}
