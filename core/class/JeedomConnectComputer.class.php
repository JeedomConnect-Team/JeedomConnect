<?php

/* * ***************************Includes********************************* */

/**
 * Computers (Windows, Mac, Linux). Firebase doesn't exist there: what a phone gets by a push waits here until
 * the app takes it through its connection (GET_EVENTS), then until the app says it has it (PUSH_RECEIVED).
 * Without that answer it is sent again: a computer that falls asleep doesn't close its connection.
 */
class JeedomConnectComputer {

	const KEY = 'computer::';

	/** Seconds before a message without answer is sent again */
	const RESEND = 30;

	const MAX_NOTIFS = 50;

	/** Values of platformOs */
	public static $_platforms = array('windows', 'macos', 'linux');

	/** Messages a computer may get, and how long they wait for it (seconds) */
	private static $_keep = array(
		'DISPLAY_NOTIF' => 604800,
		'ASK_ALREADY_ANSWERED' => 604800,
		'SET_NOTIFS_CONFIG' => 604800,
		// "allume l'écran" an hour later would only surprise
		'ACTIONS' => 300
	);

	public static function isComputer($platformOs) {
		return in_array($platformOs, self::$_platforms, true);
	}

	/**
	 * @param JeedomConnect $eqLogic
	 * @param string $type
	 * @param array $payload
	 */
	public static function add($eqLogic, $type, $payload) {
		// quick tiles, device controls: phones only
		if (!isset(self::$_keep[$type])) return;

		$apiKey = $eqLogic->getLogicalId();
		$items = self::read($apiKey, $eqLogic->getName());

		switch ($type) {
			case 'ASK_ALREADY_ANSWERED':
				// the computer never got the question: nothing to show any more
				$isWaiting = false;
				foreach ($items as $item) {
					if (
						$item['type'] == 'DISPLAY_NOTIF' && $item['sent'] == 0 &&
						($item['payload']['notificationId'] ?? null) == ($payload['notificationId'] ?? '')
					) {
						self::delete($apiKey, $item['id']);
						$isWaiting = true;
					}
				}
				if ($isWaiting) return;
				break;

			case 'SET_NOTIFS_CONFIG':
				foreach ($items as $item) {
					if ($item['type'] == $type) self::delete($apiKey, $item['id']);
				}
				break;

			case 'DISPLAY_NOTIF':
				$notifs = array_values(array_filter($items, function ($item) {
					return $item['type'] == 'DISPLAY_NOTIF';
				}));
				for ($i = 0; $i <= count($notifs) - self::MAX_NOTIFS; $i++) {
					self::delete($apiKey, $notifs[$i]['id']);
				}
				break;
		}

		$id = sprintf('%.0f', microtime(true) * 1000000);
		self::save($apiKey, array('id' => $id, 'type' => $type, 'payload' => $payload, 'time' => time(), 'sent' => 0));
	}

	/**
	 * What waits for the computer: the first messages of the same type, as one message for the app.
	 *
	 * @param JeedomConnect $eqLogic
	 * @return array|null
	 */
	public static function take($eqLogic) {
		$apiKey = $eqLogic->getLogicalId();
		$type = null;
		$payload = array();
		foreach (self::read($apiKey, $eqLogic->getName()) as $item) {
			if (time() - $item['sent'] < self::RESEND) continue;
			if ($type !== null && $type != $item['type']) break;
			$type = $item['type'];
			$payload[] = array_merge($item['payload'], array('pushId' => $item['id']));
			$item['sent'] = time();
			self::save($apiKey, $item);
		}
		if ($type === null) return null;

		JCLog::debug('send to the computer [' . $eqLogic->getName() . '] ' . $type . ' ' . json_encode($payload));
		// the settings of the notifications: one object, as everywhere else
		return JeedomConnectUtils::addTypeInPayload($type == 'SET_NOTIFS_CONFIG' ? end($payload) : $payload, $type);
	}

	/**
	 * The app has them.
	 *
	 * @param string $apiKey
	 * @param mixed $ids
	 */
	public static function received($apiKey, $ids) {
		if (!is_array($ids)) return;
		foreach ($ids as $id) {
			if (is_scalar($id) && ctype_digit(strval($id))) self::delete($apiKey, $id);
		}
	}

	/**
	 * Another device signs in, or the equipment is removed.
	 *
	 * @param string $apiKey
	 */
	public static function clear($apiKey) {
		foreach (config::searchKey(self::KEY . $apiKey . '::', 'JeedomConnect') as $row) {
			config::remove($row['key'], 'JeedomConnect');
		}
	}

	/** The messages that wait, the oldest first, without those that waited too long */
	private static function read($apiKey, $eqName) {
		$items = array();
		foreach (config::searchKey(self::KEY . $apiKey . '::', 'JeedomConnect') as $row) {
			$item = $row['value'];
			$keep = is_array($item) ? (self::$_keep[$item['type'] ?? ''] ?? 0) : 0;
			if ($keep > 0 && time() - $item['time'] <= $keep) {
				$items[] = $item;
				continue;
			}
			config::remove($row['key'], 'JeedomConnect');
			if (is_array($item) && ($item['type'] ?? '') == 'ACTIONS') {
				JCLog::warning('Action "' . ($item['payload']['action'] ?? '') . '" abandonnée : [' . $eqName . '] ne s\'est pas connecté à temps');
			}
		}
		usort($items, function ($a, $b) {
			return strcmp($a['id'], $b['id']);
		});
		return $items;
	}

	private static function save($apiKey, $item) {
		config::save(self::KEY . $apiKey . '::' . $item['id'], json_encode($item), 'JeedomConnect');
	}

	private static function delete($apiKey, $id) {
		config::remove(self::KEY . $apiKey . '::' . $id, 'JeedomConnect');
	}
}
