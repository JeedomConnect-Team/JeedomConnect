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
 * Calendars of the Agenda plugin (`calendar`), for the calendar widget: read only.
 *
 * A calendar is known by its "En cours" command (in_progress): the widget holds a list of info
 * commands like the presence one, so it is refreshed when an event starts or ends.
 * The Agenda plugin works out the occurrences; the app never computes a repetition.
 */
class JeedomConnectCalendar {

    /** longest period of one request (days) and most occurrences in its answer */
    const MAX_DAYS = 400;
    const MAX_OCCURRENCES = 6000;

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
        if ($until !== '' && substr($until, 0, 4) !== '0000') $res['until'] = substr($until, 0, 10);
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
}
