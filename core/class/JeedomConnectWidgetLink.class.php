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

require_once __DIR__ . '/JeedomConnectWidget.class.php';

/**
 * The Jeedom elements a Jeedom Connect widget uses, found in its configuration
 * (widget::<id>) and in its per-equipment customizations
 * (customData::<config key>::<id>: more infos, badge conditions, colors).
 *
 * - core "used by" lists (JeedomConnect::customUsedBy): command advanced
 *   configuration, equipment removal confirmation, link graph;
 * - command replacement in every widget (desktop/modal/replaceCmds.JeedomConnect.php),
 *   which the core's "Replace" tool doesn't do.
 *
 * Widgets reference commands by their bare id ({"id": "123", "type": ...}),
 * which the core's "#123#" search can't find. Scenarios: "scenarioId" /
 * "options.scenario_id". Conditions and texts: "#123#", "#scenario12#",
 * "#eqLogic4#".
 *
 * The core calls customUsedBy once per command (an equipment removal asks for
 * each of its commands), so every widget is read once into an index kept a
 * few seconds.
 */
class JeedomConnectWidgetLink {

	private const CACHE_TTL = 5;
	private const NODE_PREFIX = 'JeedomConnect';
	private const WIDGET_PREFIX = 'widget::';
	private const CUSTOM_DATA_PREFIX = 'customData::';

	// "id" keys under these keys are not command ids: member widgets of a
	// group (widgets / moreWidgets) and select values (choices of air-con
	// selects: {"id": "heat", "value": "Chauffage"}).
	private const NOT_CMD_ID_PARENTS = array('widgets', 'moreWidgets', 'choices');

	private static $_index = null;
	private static $_indexTime = 0;
	private static $_roomNames = array();

	private $id;
	private $conf;

	private function __construct($_id, $_conf) {
		$this->id = $_id;
		$this->conf = $_conf;
	}

	/**
	 * @param string $_type 'cmd', 'scenario' or 'eqLogic'
	 * @param int|string $_id
	 * @return JeedomConnectWidgetLink[] the widgets using that element, by widget id
	 */
	public static function searchByUse($_type, $_id) {
		if (!in_array($_type, array('cmd', 'scenario', 'eqLogic'), true) || !is_numeric($_id)) {
			return array();
		}
		$index = self::getIndex();
		$return = array();
		foreach ($index['uses'][$_type][(string) intval($_id)] ?? array() as $widgetId) {
			$return[] = new self($widgetId, $index['confs'][$widgetId]);
		}
		return $return;
	}

	private static function getIndex() {
		if (self::$_index !== null && (time() - self::$_indexTime) < self::CACHE_TTL) {
			return self::$_index;
		}
		$confs = array();
		$uses = array();
		foreach (self::readWidgets() as $widgetId => $conf) {
			$confs[$widgetId] = array(
				'name' => $conf['name'] ?? '',
				'room' => $conf['room'] ?? null,
				'type' => $conf['type'] ?? '',
				'enable' => $conf['enable'] ?? true,
			);
			$uses[$widgetId] = array('cmd' => array(), 'scenario' => array(), 'eqLogic' => array());
			self::collect($conf, null, true, $uses[$widgetId]);
		}
		// customizations of a widget that no longer exists are ignored
		foreach (self::readCustomData() as $item) {
			if (isset($uses[$item['widgetId']])) {
				self::collect($item['value'], null, true, $uses[$item['widgetId']]);
			}
		}

		$index = array('confs' => array(), 'uses' => array('cmd' => array(), 'scenario' => array(), 'eqLogic' => array()));
		foreach ($uses as $widgetId => $widgetUses) {
			$used = false;
			foreach ($widgetUses as $type => $ids) {
				foreach (array_keys($ids) as $id) {
					$index['uses'][$type][(string) $id][] = $widgetId;
					$used = true;
				}
			}
			if ($used) {
				$index['confs'][$widgetId] = $confs[$widgetId];
			}
		}
		self::$_index = $index;
		self::$_indexTime = time();
		return $index;
	}

	private static function clearIndex() {
		self::$_index = null;
	}

	/** @return array widget id (string) => configuration */
	private static function readWidgets() {
		$return = array();
		foreach (config::searchKey(self::WIDGET_PREFIX, JeedomConnectWidget::$_plugin_id) as $item) {
			$widgetId = substr($item['key'], strlen(self::WIDGET_PREFIX));
			$conf = self::decode($item['value']);
			if ($widgetId !== '' && ctype_digit($widgetId) && is_array($conf)) {
				$return[$widgetId] = $conf;
			}
		}
		return $return;
	}

	/**
	 * Per-widget customizations of every equipment / session:
	 * customData::<config key>::<widget id> (the legacy one-key-per-equipment
	 * form is migrated by the plugin and skipped here).
	 *
	 * @return array [['key', 'widgetId', 'value']]
	 */
	private static function readCustomData() {
		$return = array();
		foreach (config::searchKey(self::CUSTOM_DATA_PREFIX, JeedomConnectWidget::$_plugin_id) as $item) {
			$parts = explode('::', $item['key']);
			if (count($parts) != 3) {
				continue;
			}
			$value = self::decode($item['value']);
			$widgetId = (string) ($value['widgetId'] ?? $parts[2]);
			if (is_array($value) && ctype_digit($widgetId)) {
				$return[] = array('key' => $item['key'], 'widgetId' => $widgetId, 'value' => $value);
			}
		}
		return $return;
	}

	private static function decode($_value) {
		return is_string($_value) ? json_decode($_value, true) : $_value;
	}

	/**
	 * An "id" key holding a command id: not the widget's own id, not a member
	 * widget of a group, not a select value.
	 */
	private static function isCmdIdKey($_key, $_parent, $_isRoot) {
		return $_key === 'id' && !$_isRoot && !in_array($_parent, self::NOT_CMD_ID_PARENTS, true);
	}

	/**
	 * @param array $_node
	 * @param string|null $_parent nearest named key above $_node (list indexes skipped)
	 * @param bool $_isRoot $_node is the widget itself (its "id" is the widget id)
	 * @param array $_uses ['cmd' => [id => true], 'scenario' => [...], 'eqLogic' => [...]]
	 */
	private static function collect($_node, $_parent, $_isRoot, &$_uses) {
		foreach ($_node as $key => $value) {
			if (is_array($value)) {
				self::collect($value, is_int($key) ? $_parent : $key, false, $_uses);
				continue;
			}
			if (!is_scalar($value) || is_bool($value)) {
				continue;
			}
			$value = (string) $value;
			if (self::isCmdIdKey($key, $_parent, $_isRoot)) {
				if (ctype_digit($value)) {
					$_uses['cmd'][$value] = true;
				}
			} elseif ($key === 'scenarioId' || $key === 'scenario_id') {
				if (ctype_digit($value)) {
					$_uses['scenario'][$value] = true;
				}
			}
			if (strpos($value, '#') !== false && preg_match_all('/#(scenario|eqLogic)?(\d+)#/', $value, $matches, PREG_SET_ORDER)) {
				foreach ($matches as $match) {
					$_uses[$match[1] === '' ? 'cmd' : $match[1]][$match[2]] = true;
				}
			}
		}
	}

	/* * ********************** Command replacement *************************** */

	/**
	 * Commands used by at least one widget that no longer exist (removed
	 * equipment...), the usual source of a replacement.
	 *
	 * @return array [['source' => cmd info, 'target' => null, 'widgets' => count]]
	 */
	public static function getMissingCmds() {
		$return = array();
		foreach (self::getIndex()['uses']['cmd'] as $cmdId => $widgetIds) {
			if (!is_object(cmd::byId($cmdId))) {
				$return[] = array('source' => self::cmdInfo($cmdId), 'target' => null, 'widgets' => count($widgetIds));
			}
		}
		return $return;
	}

	/**
	 * Commands of $_sourceId used by widgets, each with the command of
	 * $_targetId that should replace it: same type (info / action), then same
	 * logical id, else same name, else same generic type (a single candidate,
	 * or a single one with the same subtype).
	 *
	 * @return array [['source' => cmd info, 'target' => cmd info|null, 'widgets' => count]]
	 */
	public static function matchEqLogicCmds($_sourceId, $_targetId) {
		$source = eqLogic::byId($_sourceId);
		$target = eqLogic::byId($_targetId);
		if (!is_object($source) || !is_object($target)) {
			throw new Exception(__('Équipement introuvable', __FILE__));
		}
		$uses = self::getIndex()['uses']['cmd'];
		$candidates = $target->getCmd();
		$return = array();
		foreach ($source->getCmd() as $cmd) {
			$count = count($uses[(string) $cmd->getId()] ?? array());
			if ($count == 0) {
				continue;
			}
			$match = self::findMatchingCmd($cmd, $candidates);
			$return[] = array(
				'source' => self::cmdInfo($cmd->getId()),
				'target' => is_object($match) ? self::cmdInfo($match->getId()) : null,
				'widgets' => $count,
			);
		}
		return $return;
	}

	private static function findMatchingCmd($_cmd, $_candidates) {
		$sameType = array();
		foreach ($_candidates as $candidate) {
			if ($candidate->getType() == $_cmd->getType()) {
				$sameType[] = $candidate;
			}
		}
		$criteria = array(
			function ($c) use ($_cmd) {
				return $_cmd->getLogicalId() != '' && $c->getLogicalId() == $_cmd->getLogicalId();
			},
			function ($c) use ($_cmd) {
				return mb_strtolower(trim($c->getName())) == mb_strtolower(trim($_cmd->getName()));
			},
			function ($c) use ($_cmd) {
				return $_cmd->getGeneric_type() != '' && $c->getGeneric_type() == $_cmd->getGeneric_type();
			},
		);
		foreach ($criteria as $criterion) {
			$found = array_values(array_filter($sameType, $criterion));
			if (count($found) > 1) {
				$found = array_values(array_filter($found, function ($c) use ($_cmd) {
					return $c->getSubType() == $_cmd->getSubType();
				}));
			}
			if (count($found) == 1) {
				return $found[0];
			}
		}
		return null;
	}

	private static function cmdInfo($_cmdId) {
		$cmd = cmd::byId($_cmdId);
		if (!is_object($cmd)) {
			return array('id' => (string) $_cmdId, 'human' => '#' . $_cmdId . '#', 'exists' => false);
		}
		return array(
			'id' => (string) $cmd->getId(),
			'human' => $cmd->getHumanName(),
			'exists' => true,
			'type' => $cmd->getType(),
			'subType' => $cmd->getSubType(),
		);
	}

	/**
	 * Checks a replacement before showing or applying it.
	 *
	 * @param array $_map source cmd id => target cmd id
	 * @return array [['source', 'target', 'error' => string|null, 'warning' => string|null,
	 *   'widgets' => [['id', 'name', 'link']]]]
	 */
	public static function previewReplaceCmds($_map) {
		$return = array();
		foreach (self::normalizeMap($_map) as $sourceId => $targetId) {
			$source = self::cmdInfo($sourceId);
			$target = self::cmdInfo($targetId);
			$error = null;
			$warning = null;
			if (!$target['exists']) {
				$error = __('La commande de remplacement n\'existe pas', __FILE__);
			} elseif ($source['exists'] && $source['type'] != $target['type']) {
				$error = __('Une commande info ne peut pas remplacer une commande action (ou l\'inverse)', __FILE__);
			} elseif ($source['exists'] && $source['subType'] != $target['subType']) {
				$warning = sprintf(__('Sous-type différent (%s → %s) : vérifiez les widgets concernés', __FILE__), $source['subType'], $target['subType']);
			}
			$widgets = array();
			foreach (self::searchByUse('cmd', $sourceId) as $link) {
				$widgets[] = array('id' => $link->getId(), 'name' => $link->getHumanName(), 'link' => $link->getLinkToConfiguration());
			}
			$return[] = array('source' => $source, 'target' => $target, 'error' => $error, 'warning' => $warning, 'widgets' => $widgets);
		}
		return $return;
	}

	/**
	 * Replaces commands in every widget and widget customization, then makes
	 * the equipments showing them send their new configuration to the app.
	 *
	 * @param array $_map source cmd id => target cmd id
	 * @return array ['widgets' => widget ids changed, 'customData' => customizations changed]
	 */
	public static function replaceCmds($_map) {
		$map = self::normalizeMap($_map);
		foreach (self::previewReplaceCmds($map) as $row) {
			if ($row['error'] !== null) {
				throw new Exception($row['source']['human'] . ' → ' . $row['target']['human'] . ' : ' . $row['error']);
			}
		}
		if (count($map) == 0) {
			return array('widgets' => array(), 'customData' => 0);
		}
		$targets = array();
		foreach (array_unique(array_values($map)) as $targetId) {
			$targets[$targetId] = cmd::byId($targetId);
		}
		JCLog::info('replaceCmds - ' . json_encode($map));

		$changedWidgets = array();
		foreach (self::readWidgets() as $widgetId => $conf) {
			$changed = false;
			self::replaceIn($conf, null, true, $map, $targets, $changed);
			if ($changed) {
				JeedomConnectWidget::saveConfig($conf, $widgetId);
				$changedWidgets[$widgetId] = true;
				JCLog::info('replaceCmds - widget ' . $widgetId . ' (' . ($conf['name'] ?? '') . ') updated');
			}
		}
		$changedCustomData = 0;
		foreach (self::readCustomData() as $item) {
			$value = $item['value'];
			$changed = false;
			self::replaceIn($value, null, true, $map, $targets, $changed);
			if ($changed) {
				config::save($item['key'], json_encode($value), JeedomConnectWidget::$_plugin_id);
				$changedWidgets[$item['widgetId']] = true;
				$changedCustomData++;
				JCLog::info('replaceCmds - ' . $item['key'] . ' updated');
			}
		}
		self::clearIndex();

		$widgetIds = array_map('strval', array_keys($changedWidgets));
		if (count($widgetIds) > 0) {
			JeedomConnect::checkAllEquimentsAndUpdateConfigs($widgetIds);
		}
		return array('widgets' => $widgetIds, 'customData' => $changedCustomData);
	}

	/** @return array source id (string) => target id (string), numeric ids only, no identity */
	private static function normalizeMap($_map) {
		$return = array();
		if (!is_array($_map)) {
			return $return;
		}
		foreach ($_map as $sourceId => $targetId) {
			$sourceId = trim((string) $sourceId, " #\t");
			$targetId = trim((string) $targetId, " #\t");
			if (!ctype_digit($sourceId) || !ctype_digit($targetId) || $sourceId === $targetId) {
				continue;
			}
			$return[$sourceId] = $targetId;
		}
		return $return;
	}

	/**
	 * Same rules as collect(). An object whose "id" was replaced describes
	 * that command: its type / subType follow the new command, and the choices
	 * cached for a select are read again (the plugin also re-reads them when
	 * it generates the configuration).
	 */
	private static function replaceIn(&$_node, $_parent, $_isRoot, $_map, $_targets, &$_changed) {
		$replacedBy = null;
		foreach ($_node as $key => &$value) {
			if (is_array($value)) {
				self::replaceIn($value, is_int($key) ? $_parent : $key, false, $_map, $_targets, $_changed);
				continue;
			}
			if (!is_scalar($value) || is_bool($value)) {
				continue;
			}
			$string = (string) $value;
			if (self::isCmdIdKey($key, $_parent, $_isRoot) && isset($_map[$string])) {
				$value = is_int($value) ? intval($_map[$string]) : $_map[$string];
				$replacedBy = $_targets[$_map[$string]];
				$_changed = true;
				continue;
			}
			if (strpos($string, '#') !== false) {
				$new = preg_replace_callback('/#(\d+)#/', function ($match) use ($_map) {
					return isset($_map[$match[1]]) ? '#' . $_map[$match[1]] . '#' : $match[0];
				}, $string);
				if ($new !== $string) {
					$value = $new;
					$_changed = true;
				}
			}
		}
		unset($value);

		if (is_object($replacedBy)) {
			if (isset($_node['type']) && in_array($_node['type'], array('info', 'action'), true)) {
				$_node['type'] = $replacedBy->getType();
			}
			foreach (array('subType', 'subtype') as $subTypeKey) {
				if (isset($_node[$subTypeKey])) {
					$_node[$subTypeKey] = $replacedBy->getSubType();
				}
			}
			if (array_key_exists('choices', $_node)) {
				if ($replacedBy->getSubType() == 'select') {
					$_node['choices'] = JeedomConnect::getChoiceData($replacedBy->getId());
				} else {
					unset($_node['choices']);
				}
			}
		}
	}

	/* * ********************** Core "used by" object *************************** */

	public function getId() {
		return $this->id;
	}

	/**
	 * Shown as is by the core (command configuration: "Plugin(s) JeedomConnect"),
	 * so it carries the room to tell widgets of the same name apart.
	 */
	public function getName() {
		return $this->getHumanName();
	}

	public function getHumanName() {
		$name = trim((string) $this->conf['name']);
		if ($name === '') {
			$name = __('Widget', __FILE__) . ' ' . $this->id;
		}
		$room = self::getRoomName($this->conf['room']);
		return ($room === '' ? '' : '[' . $room . ']') . '[' . $name . ']';
	}

	public function getIsEnable() {
		return $this->conf['enable'] === false || $this->conf['enable'] === 0 || $this->conf['enable'] === '0' ? 0 : 1;
	}

	/**
	 * Widget list of the plugin page, the "jcWidgetId" parameter opens that widget.
	 */
	public function getLinkToConfiguration() {
		return 'index.php?v=d&m=JeedomConnect&p=JeedomConnect&jcWidgetId=' . $this->id;
	}

	public function toArray() {
		return array(
			'id' => $this->id,
			'name' => $this->getName(),
			'humanName' => $this->getHumanName(),
			'type' => $this->conf['type'],
			'isEnable' => $this->getIsEnable(),
			'link' => $this->getLinkToConfiguration(),
		);
	}

	/**
	 * Node of the core link graph. A leaf: the widget's own links are not
	 * followed. Its id must be the plugin id + getId(), the key the core uses
	 * for the link (addGraphLink).
	 */
	public function getLinkData(&$_data = array('node' => array(), 'link' => array()), $_level = 0, $_drill = null) {
		$nodeId = self::NODE_PREFIX . $this->id;
		if (isset($_data['node'][$nodeId])) {
			return;
		}
		$_level++;
		if ($_drill !== null && $_level > $_drill) {
			return $_data;
		}
		$_data['node'][$nodeId] = array(
			'id' => $nodeId,
			'name' => $this->getName(),
			'type' => __('Widget Jeedom Connect', __FILE__),
			'width' => 60,
			'height' => 60,
			'fontweight' => ($_level == 1) ? 'bold' : 'normal',
			'image' => 'plugins/JeedomConnect/plugin_info/JeedomConnect_icon.png',
			'isActive' => $this->getIsEnable(),
			'title' => $this->getHumanName() . ' (' . __('widget', __FILE__) . ' ' . $this->id . ')',
			'url' => $this->getLinkToConfiguration(),
		);
		return $_data;
	}

	private static function getRoomName($_room) {
		if ($_room === null || $_room === '') {
			return '';
		}
		if ($_room === 'global') {
			return 'Global';
		}
		$key = (string) $_room;
		if (!array_key_exists($key, self::$_roomNames)) {
			$object = is_numeric($_room) ? jeeObject::byId($_room) : null;
			self::$_roomNames[$key] = is_object($object) ? $object->getName() : '';
		}
		return self::$_roomNames[$key];
	}
}
