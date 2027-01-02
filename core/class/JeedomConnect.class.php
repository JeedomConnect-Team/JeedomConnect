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

/* * ***************************Includes********************************* */

require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/JeedomConnectWidget.class.php';
require_once dirname(__FILE__) . '/JeedomConnectWidgetLink.class.php';
require_once dirname(__FILE__) . '/JeedomConnectActions.class.php';
require_once dirname(__FILE__) . '/JeedomConnectComputer.class.php';
require_once dirname(__FILE__) . '/JeedomConnectUtils.class.php';
require_once dirname(__FILE__) . '/JeedomConnectLogs.class.php';
require_once dirname(__FILE__) . '/JeedomConnectDeviceControl.class.php';
require_once dirname(__FILE__) . '/JeedomConnectCar.class.php';
require_once dirname(__FILE__) . '/JeedomConnectCalendar.class.php';
require_once dirname(__FILE__) . '/JeedomConnectAutomations.class.php';
require_once dirname(__FILE__) . '/Go2rtc.class.php';
require_once dirname(__FILE__) . '/CloudflareTunnel.class.php';
require_once dirname(__FILE__) . "/apiHelper.class.php";


class JeedomConnect extends eqLogic {

	public static $_widgetPossibility = array('custom' => true);
	/*     * *************************Attributs****************************** */

	private const PYTHON_PATH = __DIR__ . '/../../resources/venv/bin/python3';
	// a position older than this (seconds) isn't the current one
	private const GEOLOC_MAX_AGE = 300;
	public static $_initialConfig = array(
		'type' => 'JEEDOM_CONFIG',
		'formatVersion' => '1.0',
		'idCounter' => 0,
		'payload' => array(
			'configVersion' => 0,
			'tabs' => array(),
			'sections' => array(),
			'rooms' => array(),
			'groups' => array(),
			'summaries' => array(),
			'widgets' => array()
		)
	);

	public static $_notifConfig = array(
		'idCounter' => 0,
		'channels' => array(
			array(
				'id' => 'default',
				'name' => 'Défaut'
			)
		),
		'notifs' => array(
			array(
				'id' => 'defaultNotif',
				'name' => 'Notification',
				'channel' => 'default',
				'index' => 0
			)
		)
	);


	public static function pluginGenericTypes() {
		$generics = array(
			'GEOLOCATION' => array(
				'name' => __('Géolocalisation', __FILE__),
				'familyid' => 'tracking',
				'family' => __('Géolocalisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('other')
			),
			'AC_ON' => array(
				'name' => __('Climatiseur ON', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Action',
				'subtype' => array('other')
			),
			'AC_OFF' => array(
				'name' => __('Climatiseur OFF', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Action',
				'subtype' => array('other')
			),
			'AC_STATE' => array(
				'name' => __('Climatiseur Etat', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('binary')
			),
			'AC_TEMPERATURE' => array(
				'name' => __('Climatiseur Température', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('numeric')
			),
			'AC_SET_TEMPERATURE' => array(
				'name' => __('Climatiseur Consigne Température', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Action',
				'subtype' => array('slider')
			),
			'AC_SET_MODE' => array(
				'name' => __('Climatiseur Mode', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Action',
				'subtype' => array('select')
			),
			'AC_MODE' => array(
				'name' => __('Climatiseur Mode', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('other')
			),
			'AC_SET_FAN_MODE' => array(
				'name' => __('Climatiseur Ventillation Mode', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Action',
				'subtype' => array('select')
			),
			'AC_FAN_MODE' => array(
				'name' => __('Climatiseur Ventillation Mode', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('other')
			),
			'AC_INDOOR_TEMPERATURE' => array(
				'name' => __('Climatiseur Température Intérieur', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('numeric')
			),
			'AC_OUTDOOR_TEMPERATURE' => array(
				'name' => __('Climatiseur Température Extérieur', __FILE__),
				'familyid' => 'ac',
				'family' => __('Climatisation', __FILE__),
				'type' => 'Info',
				'subtype' => array('numeric')
			),
		);
		return $generics;
	}

	public static $_plugin_config_dir = __DIR__ . '/../config/';
	public static $_plugin_info_dir = __DIR__ . '/../../plugin_info/';
	public static $_data_dir = __DIR__ . '/../../data/';
	public static $_config_dir = __DIR__ . '/../../data/configs/';
	public static $_qr_dir = __DIR__ . '/../../data/qrcodes/';
	public static $_notif_dir = __DIR__ . '/../../data/notifs/';
	public static $_backup_dir = __DIR__ . '/../../data/backups/';
	public static $_notif_bin_dir = __DIR__ . "/../../resources/sendNotif/";

	public static $_volumeType = array(
		"alarm" => "Alarme",
		"call" => "Appel",
		"music" => "Musique",
		"notification" => "Notification",
		"ring" => "Sonnerie",
		"system" => "Système",
	);

	/*     * ***********************Methode static*************************** */

	/**
	 * Core extension point (cmd / eqLogic / scenario ::getUsedBy): lists the
	 * Jeedom Connect widgets using that element in the core's "used by" lists
	 * (command configuration, equipment removal, link graph).
	 *
	 * @param string $_type 'cmd', 'eqLogic' or 'scenario'
	 * @param int $_id
	 * @return JeedomConnectWidgetLink[]
	 */
	public static function customUsedBy($_type, $_id) {
		try {
			return JeedomConnectWidgetLink::searchByUse($_type, $_id);
		} catch (Throwable $e) {
			// never break the core page asking
			JCLog::warning('customUsedBy ' . $_type . ' ' . $_id . ' - ' . $e->getMessage());
			return array();
		}
	}

	public static function cron5() {
		// Tunnel des widgets webview : relancé s'il s'est arrêté.
		try {
			CloudflareTunnel::watchdog();
		} catch (Exception $e) {
			JCLog::warning('cron5 cloudflared : ' . $e->getMessage());
		}
	}

	public static function cronDaily() {
		// Identifiants TURN propres à go2rtc (25 h) : renouvelés chaque nuit.
		try {
			Go2rtc::dailyRefresh();
		} catch (Exception $e) {
			JCLog::warning('cronDaily go2rtc : ' . $e->getMessage());
		}
	}

	/*     * ********************** DAEMON MANAGEMENT *************************** */

	public static function deamon_info() {
		$return = array();
		$return['log'] = __CLASS__;
		$return['state'] = 'nok';

		$pid_file = jeedom::getTmpFolder(__CLASS__) . '/deamon.pid';

		// $serverExist = count(system::ps('core/php/server.php')) > 0;
		if (file_exists($pid_file)) {
			if (@posix_getsid(trim(file_get_contents($pid_file)))) {
				$return['state'] = 'ok';
			} else {
				shell_exec(system::getCmdSudo() . 'rm -rf ' . $pid_file . ' 2>&1 > /dev/null');
			}
		}

		if (!self::useWebsocket()) {
			if ($return['state'] == 'ok') self::deamon_stop();
			$return['state'] == 'nok';
			$return['launchable'] = 'nok';
			$return['launchable_message'] = 'Aucun équipement utilise le websocket';
			return $return;
		}

		$return['launchable'] = 'ok';
		$return['last_launch'] = config::byKey('lastDeamonLaunchTime', __CLASS__, __('Inconnue', __FILE__));
		return $return;
	}


	public static function deamon_start() {
		self::deamon_stop();
		JCLog::info('Starting daemon');

		$deamon_info = self::deamon_info();
		if ($deamon_info['launchable'] != 'ok') {
			throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
		}
		if (!file_exists(self::PYTHON_PATH)) {
			throw new Exception(__("VENV n'est pas disponible. Veuillez réinstaller les dépendances", __FILE__));
		}

		$daemonLogConfig = config::byKey('daemonLog', __CLASS__, 'parent');
		$daemonLog = ($daemonLogConfig == 'parent') ? log::getLogLevel(__CLASS__) : $daemonLogConfig;

		$JCapiKey = jeedom::getApiKey(__CLASS__);
		$JCapiKeySize = strlen($JCapiKey);


		$parent_path = realpath(dirname(__FILE__) . '/../..'); // répertoire parent du démon
		$cmd = 'cd ' . escapeshellarg($parent_path) . ' && ' . self::PYTHON_PATH . ' -m resources.JeedomConnectd.JeedomConnectd'; // nom du démon à modifier
		$cmd .= ' --loglevel ' . log::convertLogLevel($daemonLog); // log::convertLogLevel(log::getLogLevel(__CLASS__));
		$cmd .= ' --socketport ' . config::byKey('socketport', __CLASS__, '58090'); // port socket - échange entre le démon en PY et l'api jeedom
		$cmd .= ' --websocketport ' . config::byKey('port', __CLASS__, '8090'); // port d'écoute du démon pour échange avec l'application JC
		$cmd .= ' --callback ' . network::getNetworkAccess('internal', 'proto:127.0.0.1:port:comp') . '/plugins/JeedomConnect/core/api/JeedomConnect.api.php'; // chemin de la callback url à modifier (voir ci-dessous)
		$cmd .= ' --apikey ' . $JCapiKey; // l'apikey pour authentifier les échanges suivants
		$cmd .= ' --pid ' . jeedom::getTmpFolder(__CLASS__) . '/deamon.pid'; // et on précise le chemin vers le pid file (ne pas modifier)
		$cmd .= ' --trace ' . config::byKey('traceLog', 'JeedomConnect', 0); // verbose ou non
		JCLog::debug('Starting daemon with cmd >>' . str_replace($JCapiKey, str_repeat('*', $JCapiKeySize), $cmd) . '<<');
		exec($cmd . ' >> ' . log::getPathToLog('JeedomConnect_daemon') . ' 2>&1 &'); // 'template_daemon' est le nom du log pour votre démon, vous devez nommer votre log en commençant par le pluginid pour que le fichier apparaisse dans la page de config

		$i = 0;
		while ($i < 10) {
			$deamon_info = self::deamon_info();
			if ($deamon_info['state'] == 'ok') {
				break;
			}
			sleep(1);
			$i++;
		}
		if ($i >= 10) {
			log::add(__CLASS__, 'error', __('Impossible de lancer le démon, vérifiez le log', __FILE__), 'unableStartDeamon');
			return false;
		}
		message::removeAll(__CLASS__, 'unableStartDeamon');
		return true;
	}

	public static function deamon_stop() {
		JCLog::info('Stopping daemon');
		$pid_file = jeedom::getTmpFolder(__CLASS__) . '/deamon.pid'; // ne pas modifier
		if (file_exists($pid_file)) {
			$pid = intval(trim(file_get_contents($pid_file)));
			system::kill($pid);
		}
		system::kill('JeedomConnectd.py');
		sleep(1);
	}

	public static function sendToDaemon($params) {
		$deamon_info = self::deamon_info();
		if ($deamon_info['state'] != 'ok') {
			throw new Exception("Le démon n'est pas démarré");
		}
		$params['jeedomApiKey'] = jeedom::getApiKey(__CLASS__);
		// one invalid character in a single value (text cut by a device...) used to make json_encode answer
		// false: an empty message was sent, which stopped the daemon (forum 152804)
		$payLoad = json_encode($params, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
		if (json_last_error() !== JSON_ERROR_NONE) {
			JCLog::warning('Message ' . ($params['type'] ?? '?') . ' for the daemon: ' . json_last_error_msg());
		}
		if (!is_string($payLoad) || $payLoad === '') {
			JCLog::error('Message ' . ($params['type'] ?? '?') . ' not sent to the daemon, it could not be encoded');
			return;
		}
		$socket = socket_create(AF_INET, SOCK_STREAM, 0);
		socket_connect($socket, '127.0.0.1', config::byKey('socketport', __CLASS__, '58090')); //port par défaut de votre plugin à modifier
		socket_write($socket, $payLoad, strlen($payLoad));
		socket_close($socket);
	}

	/*     * -------------------------------- END DAEMON -------------------------------- */

	/*     * ********************** DEPENDANCIES MANAGEMENT *************************** */

	public static function dependancy_install() {
		// exec("sudo dos2unix " . dirname(__FILE__) . '/../../resources/install_apt.sh ');
		log::remove(__CLASS__ . '_dep');
		return array(
			'script' => dirname(__FILE__) . '/../../resources/install_apt.sh ',
			'log' => log::getPathToLog(__CLASS__ . '_dep')
		);
	}

	public static function dependancy_info() {
		$return = array();
		$return['log'] = log::getPathToLog(__CLASS__ . '_dependance');
		$return['progress_file'] = jeedom::getTmpFolder(__CLASS__) . '/dependance';
		$return['state'] = 'ok';
		if (file_exists(jeedom::getTmpFolder(__CLASS__) . '/dependance')) {
			$return['state'] = 'in_progress';
		} elseif (!self::pythonRequirementsInstalled(self::PYTHON_PATH, __DIR__ . '/../../resources/requirements.txt')) {
			$return['state'] = 'nok';
		}
		return $return;
	}

	/**
	 * copyrigth : Mips2648
	 *
	 * @param string $pythonPath
	 * @param string $requirementsPath
	 * @return void
	 */
	private static function pythonRequirementsInstalled(string $pythonPath, string $requirementsPath) {
		if (!file_exists($pythonPath) || !file_exists($requirementsPath)) {
			return false;
		}
		exec("{$pythonPath} -m pip freeze", $packages_installed);
		$packages = join("||", $packages_installed);
		// Noms installés normalisés (PEP 503 : casse et -/_/. équivalents),
		// pour les lignes de requirements.txt SANS contrainte de version
		// (cas de toutes les lignes actuelles) : la regex ci-dessous ne
		// reconnaît que "paquet==x"/">="/"~=" et ignorait donc silencieusement
		// ces lignes - un paquet absent du venv (ex. websocket-client, requis
		// par resources/webrtcBridge.py) laissait les dépendances "OK" alors
		// que le pont WebRTC ne pouvait pas démarrer ("Impossible de démarrer
		// le pont WebRTC", constaté chez un utilisateur), sans jamais inviter
		// à les réinstaller.
		$normalize = function ($name) {
			return strtolower(preg_replace('/[-_.]+/', '-', trim($name)));
		};
		$installedNames = array();
		foreach ($packages_installed as $installedLine) {
			if (preg_match('/^([A-Za-z0-9][A-Za-z0-9._-]*)\s*(==|@)/', $installedLine, $m) === 1) {
				$installedNames[$normalize($m[1])] = true;
			}
		}
		exec("cat {$requirementsPath}", $packages_needed);
		foreach ($packages_needed as $line) {
			$line = trim($line);
			if ($line === '' || strpos($line, '#') === 0) {
				continue;
			}
			if (preg_match('/^([A-Za-z0-9][A-Za-z0-9._-]*)$/', $line, $bare) === 1) {
				if (!isset($installedNames[$normalize($bare[1])])) {
					return false;
				}
				continue;
			}
			if (preg_match('/([^\s]+)[\s]*([>=~]=)[\s]*([\d+\.?]+)$/', $line, $need) === 1) {
				if (preg_match('/' . $need[1] . '==([\d+\.?]+)/', $packages, $install) === 1) {
					if ($need[2] == '==' && $need[3] != $install[1]) {
						return false;
					} elseif (version_compare($need[3], $install[1], '>')) {
						return false;
					}
				} else {
					return false;
				}
			}
		}
		return true;
	}

	/*     * ---------------------- END DEPENDANCIES -------------------------------- */


	/*     * ********************** NOTIF INSTALL MANAGEMENT *************************** */

	public static function install_notif() {
		array_map('unlink', glob(__DIR__ . '/../../resources/sendNotif/vNotif*'));

		$filename = self::getSendNotifBin();
		JCLog::debug('installation notif bin type >> ' . $filename);

		$pluginInfo = self::getPluginInfo();
		JCLog::debug('plugin info => ' . json_encode($pluginInfo));

		$version = 'tag_notifBin_stable'; // single channel since 1.31.0 (tag_notifBin_beta kept for older plugins)
		JCLog::debug('   looking for version => ' . json_encode($version));
		$tag = $pluginInfo[$version] ?? 'unknown';
		if ($tag == 'unknown') throw new Exception("Version notification non disponible => " . $version);

		@mkdir(self::$_notif_bin_dir);
		$destination_dir = self::getSendNotifBinPath();
		JCLog::debug('   destination_dir : ' . $destination_dir);

		$sh_path = realpath(self::$_notif_bin_dir . "/../../resources/installNotifBin.sh");
		if (!is_executable($sh_path)) {
			chmod($sh_path, 0755);
		}

		$cmd = $sh_path . " $tag $filename $destination_dir >> " . log::getPathToLog(__CLASS__);
		JCLog::debug('   cmd : ' . $cmd);
		shell_exec($cmd);
	}

	public static function install_notif_info() {

		$sendNotifBin = self::getSendNotifBinPath();

		if (!file_exists($sendNotifBin)) {
			JCLog::trace($sendNotifBin . ' not found ... ');
			return 'nok';
		}

		return 'ok';
	}

	public static function backupExclude() {
		return [
			'resources/sendNotif/',
			'resources/go2rtc/'
		];
	}

	/*     * ---------------------- END NOTIF INSTALL -------------------------------- */

	public static function useWebsocket() {
		/** @param JeedomConnect $eqLogic */
		$daemonRequired = false;
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			if ($eqLogic->getConfiguration('useWs', false)) {
				$daemonRequired = true;
				break;
			}
		}
		return $daemonRequired;
	}

	/**
	 * Check if websocket is acitvated at least on one equipment, if not and if daemon is started
	 * then displays a message in jeedom console to let the user know that the daemon seems not required
	 * for his current need, and that this functionnality can be disabled. 
	 *
	 * @return void
	 */
	public static function checkDaemon() {
		/**
		 * @param JeedomConnect $eqLogic
		 */
		$daemonRequired = self::useWebsocket();

		if (!$daemonRequired) {
			JCLog::warning("le démon n'est pas nécessaire !");
			$plugin = plugin::byId('JeedomConnect');
			$daemon_info = $plugin->deamon_info();
			$msg = ($daemon_info['state'] == 'ok') ?
				"Il semblerait que le démon du plugin JC soit actif alors que tu n'en as pas besoin puisqu'aucun de tes équipements n'utilise la connexion par websocket.
			 Tu peux donc le stopper." : '';
			$msg .= $daemon_info['auto'] ? ' Tu peux également désactiver la gestion automatique du démon.' : '';

			if ($msg != '') message::add('JeedomConnect',  $msg);
		}

		return;
	}

	public static function removeBackupFiles() {
		return JeedomConnectUtils::removeBackupFiles();
	}

	public static function backup() {
		JeedomConnectWidget::exportWidgetConf();
		JeedomConnectWidget::exportWidgetCustomConf();

		foreach (self::getAllJCequipment() as $eqLogic) {
			$apiKey = $eqLogic->getLogicalId();

			$bkpDir = self::$_backup_dir . $apiKey;
			if (!is_dir($bkpDir))  @mkdir($bkpDir, 0755, true);

			// one file per session: config-<config key>.json
			foreach ($eqLogic->getSessions() as $session) {
				$configKey = $eqLogic->getConfigKey($session['id']);
				$configFile = realpath(self::$_config_dir) . '/' . $configKey . '.json';
				if (!file_exists($configFile)) continue;
				$configFileContent = JeedomConnectUtils::getFileContent($configFile);

				if (array_key_exists('formatVersion', $configFileContent)) {
					$content = JeedomConnectUtils::addTypeInPayload($configFileContent, 'JC_EXPORT_EQLOGIC_CONFIG');
					file_put_contents($bkpDir . '/config-' . $configKey . '.json', json_encode($content, JSON_PRETTY_PRINT));
				} else {
					JCLog::warning("no backup up of config file, because it's a bad one => " . json_encode($configFileContent));
				}
			}

			$notifFile = realpath(self::$_notif_dir) . '/' . $apiKey . '.json';
			if (file_exists($notifFile)) copy($notifFile, $bkpDir . '/notif-' . $apiKey . '.json');
		}
	}

	public static function copyNotifConfig($oldApiKey, $newApiKey) {
		$notif_file = self::$_notif_dir . $oldApiKey . ".json";
		$notif_file_new = self::$_notif_dir . $newApiKey . ".json";

		if (file_exists($notif_file)) {
			JCLog::debug('Copying notification config file');
			copy($notif_file, $notif_file_new);
		}
	}

	public static function copyBackupConfig($oldApiKey, $newApiKey) {
		$backupDir = JeedomConnect::$_backup_dir . $oldApiKey;
		$backupDir_new = JeedomConnect::$_backup_dir . $newApiKey;

		if (is_dir($backupDir)) {
			JCLog::debug('Copying backup config folder');
			JeedomConnectUtils::recurse_copy($backupDir, $backupDir_new);
		}
	}

	public static function copyConfig($from, $to) {

		$config_file_model = self::$_config_dir . $from . ".json";
		if (!file_exists($config_file_model)) {
			JCLog::warning('file ' . $config_file_model . ' does not exist');
			return null;
		}
		$configFile = file_get_contents($config_file_model);

		// $from / $to: config keys (<apiKey> = default session, <apiKey>-<sessionId>)
		foreach ($to as $item) {

			if ($item != $from) {

				$eqLogic = self::byConfigKey($item);
				if (!is_object($eqLogic)) {
					JCLog::debug('no object found for ' . $item);
					continue;
				}
				$config_file_destination = self::$_config_dir . $item . ".json";
				try {
					JCLog::debug('Copying config file from ' . $from . ' to ' . $item);
					file_put_contents($config_file_destination, $configFile);
					$eqLogic->generateNewConfigVersion();
				} catch (Exception $e) {
					JCLog::error('Unable to write file : ' . $e->getMessage());
				}
			}
		}

		return true;
	}

	public function cleanCustomData() {
		$apiKey = $this->getConfigKey();
		$customData = config::searchKey('customData::' . $apiKey . '::', 'JeedomConnect');

		if (!empty($customData)) {
			$config = $this->getConfig(true);
			if (is_null($config)) return;

			foreach ($customData as $item) {
				$search = array_search($item['value']['widgetId'], array_column($config['payload']['widgets'], 'widgetId'));
				if ($search === false) {
					JCLog::debug('removing custom data (not used anymore) : ' . $item['value']['widgetId']);
					config::remove('customData::' . $apiKey . '::' . $item['value']['widgetId'], 'JeedomConnect');
					$this->removeCustomConf($item['value']['widgetId']);
				}
			}
		}
	}


	/*     * ********************* Sessions (multi-session) ************************* */
	/*
	 * A session is one layout of this equipment (menus, grids, widgets, custom data). The phone shows
	 * one at a time and switches with SET_SESSION. The default session ('') is the historical layout:
	 * data/configs/<apiKey>.json, customData::<apiKey>::<widgetId>, configuration 'configVersion'.
	 * Another session <sid> uses the config key <apiKey>-<sid> instead of the api key, and keeps its
	 * version in its entry of the configuration 'jcSessions' ([{id, name, version}]).
	 * Versions are unique across the sessions of an equipment (next = highest + 1): the SSE loop and
	 * the websocket daemon only track a version, they must see a change when the phone switches.
	 * The config methods use the active session (configuration 'jcActiveSession', chosen by the
	 * phone), unless setSession() / withSession() chose another one on this object (desktop editor,
	 * loops over the sessions). Car and Device Controls always use the default session.
	 */
	const DEFAULT_SESSION_NAME = 'Principale';

	/** @var string|null session chosen on this object only (not saved: Jeedom skips '_' fields) */
	private $_session = null;

	public static function isValidSessionId($sid) {
		return is_string($sid) && preg_match('/^[a-z0-9]{1,16}$/', $sid) === 1;
	}

	/**
	 * @return array [{id, name, version}], default session first
	 */
	public function getSessions() {
		$sessions = array(array(
			'id' => '',
			'name' => $this->getConfiguration('jcDefaultSessionName', '') ?: self::DEFAULT_SESSION_NAME,
			'version' => intval($this->getConfiguration('configVersion', 0)),
		));
		$stored = $this->getConfiguration('jcSessions', array());
		if (!is_array($stored)) return $sessions;
		foreach ($stored as $session) {
			if (!is_array($session) || !self::isValidSessionId($session['id'] ?? null)) continue;
			$sessions[] = array(
				'id' => $session['id'],
				'name' => $session['name'] ?? $session['id'],
				'version' => intval($session['version'] ?? 0),
			);
		}
		return $sessions;
	}

	/** Sessions as sent to the phone: [{id, name, widgets}] (widgets = number placed in it) */
	public function getSessionsForApp() {
		return array_map(function ($session) {
			return array('id' => $session['id'], 'name' => $session['name'], 'widgets' => $this->getSessionWidgetCount($session['id']));
		}, $this->getSessions());
	}

	public function hasSession($sid) {
		if ($sid === '') return true;
		return is_string($sid) && in_array($sid, array_column($this->getSessions(), 'id'), true);
	}

	/** Session used by the config methods of this object */
	public function getSessionId() {
		$sid = $this->_session ?? (string) $this->getConfiguration('jcActiveSession', '');
		return $this->hasSession($sid) ? $sid : '';
	}

	/**
	 * Chooses the session of this object only (null = the active one again)
	 * @return JeedomConnect
	 */
	public function setSession($sid) {
		if ($sid !== null && !$this->hasSession($sid)) {
			throw new Exception(__('Session inconnue', __FILE__) . ' : ' . $sid);
		}
		$this->_session = $sid;
		return $this;
	}

	/** Runs $fn($this) with another session chosen on this object, then restores the previous choice */
	public function withSession($sid, $fn) {
		$previous = $this->_session;
		$this->setSession($sid);
		try {
			return $fn($this);
		} finally {
			$this->_session = $previous;
		}
	}

	/** Runs $fn($this) for every session of this equipment */
	public function forEachSession($fn) {
		foreach ($this->getSessions() as $session) {
			$this->withSession($session['id'], $fn);
		}
	}

	/**
	 * The app now knows (or no longer knows) some widget types (JeedomConnectUtils::adaptConfigToApp): new
	 * version of the configs holding them, else the phone keeps the converted widgets it already has
	 */
	public function renewConfigsWithTypes($types) {
		$holds = function ($config) use ($types) {
			return count(array_intersect($types, array_column($config['payload']['widgets'] ?? array(), 'type'))) > 0;
		};
		$this->forEachSession(function ($eqLogic) use ($holds) {
			if ($holds($eqLogic->getGeneratedConfigFile())) $eqLogic->generateNewConfigVersion();
		});
		$external = $this->getExternalWidgetIds();
		if (count($external) > 0 && $holds($this->getExternalConfig())) $this->saveExternalWidgets($external);
	}

	/** The session the phone shows (SET_SESSION, CONNECT) */
	public function setActiveSession($sid) {
		if (!$this->hasSession($sid)) {
			throw new Exception(__('Session inconnue', __FILE__) . ' : ' . $sid);
		}
		if ((string) $this->getConfiguration('jcActiveSession', '') === $sid) return;
		JCLog::info('Session "' . $this->getSessionName($sid) . '" shown on ' . $this->getName());
		$this->setConfiguration('jcActiveSession', $sid);
		$this->save(true);
		$this->checkAndUpdateCmd(self::SESSION_INFO_CMD, $this->getSessionName($sid));
	}

	public function getSessionName($sid = null) {
		if ($sid === null) $sid = $this->getSessionId();
		foreach ($this->getSessions() as $session) {
			if ($session['id'] === $sid) return $session['name'];
		}
		return $sid;
	}

	/**
	 * Widgets placed in a session: entries of its saved layout (group members and widgets of another
	 * Jeedom included), as listed by the configuration assistant
	 */
	public function getSessionWidgetCount($sid) {
		$file = self::$_config_dir . $this->getConfigKey($sid) . '.json';
		// sent with every config (getSessionsForApp): the file is read again only when it changed
		clearstatcache(true, $file);
		$mtime = @filemtime($file);
		if ($mtime === false) return 0;
		$cached = self::$_sessionWidgetCounts[$file] ?? null;
		if (is_array($cached) && $cached['mtime'] === $mtime) return $cached['count'];
		$config = json_decode(file_get_contents($file), true);
		$widgets = $config['payload']['widgets'] ?? array();
		$count = is_array($widgets) ? count($widgets) : 0;
		self::$_sessionWidgetCounts[$file] = array('mtime' => $mtime, 'count' => $count);
		return $count;
	}

	/** @var array number of widgets of each session config file read in this process: {file: {mtime, count}} */
	private static $_sessionWidgetCounts = array();

	/** Session name followed by its number of widgets, for the desktop lists */
	public function getSessionLabel($session) {
		$count = $this->getSessionWidgetCount($session['id']);
		return $session['name'] . ' (' . $count . ' ' . ($count > 1 ? __('widgets', __FILE__) : __('widget', __FILE__)) . ')';
	}

	/** logicalIds of the commands "Session" (action, select) and "Session affichée" (info) */
	const SESSION_CMD = 'setSession';
	const SESSION_INFO_CMD = 'activeSession';
	/** key of the default session in the list of the "Session" command (its id '' can't be a select key) */
	const DEFAULT_SESSION_KEY = 'main';

	/**
	 * Session of a value given to the "Session" command: its list key (session id, 'main' = default
	 * session) or, for scenarios, a session name (case and spaces ignored); null if none
	 */
	public function findSessionId($value) {
		$value = trim((string) $value);
		if ($value === '' || $value === self::DEFAULT_SESSION_KEY) return '';
		if ($this->hasSession($value)) return $value;
		$normalize = function ($text) {
			return mb_strtolower(preg_replace('/\s+/', '', (string) $text));
		};
		foreach ($this->getSessions() as $session) {
			if ($normalize($session['name']) === $normalize($value)) return $session['id'];
		}
		return null;
	}

	/**
	 * Commands "Session" (action, select: makes the app show that session, e.g. from a scenario) and
	 * "Session affichée" (info: name of the session shown). The list follows the sessions: called
	 * when they change and at every save of the equipment (creates them on existing equipments).
	 */
	public function updateSessionCmds() {
		if ($this->isWidgetMap() || $this->getId() == '') return;

		$info = $this->getCmd('info', self::SESSION_INFO_CMD);
		if (!is_object($info)) {
			$info = new JeedomConnectCmd();
			$info->setLogicalId(self::SESSION_INFO_CMD);
			$info->setEqLogic_id($this->getId());
			$info->setName(__('Session affichée', __FILE__));
			$info->setType('info');
			$info->setSubType('string');
			$info->setIsVisible(0);
			$info->setOrder(14);
			$info->save();
		}

		$listValue = implode(';', array_map(function ($session) {
			$key = ($session['id'] === '') ? self::DEFAULT_SESSION_KEY : $session['id'];
			return $key . '|' . str_replace(array('|', ';'), ' ', $session['name']);
		}, $this->getSessions()));
		$action = $this->getCmd('action', self::SESSION_CMD);
		if (!is_object($action)) {
			$action = new JeedomConnectCmd();
			$action->setLogicalId(self::SESSION_CMD);
			$action->setEqLogic_id($this->getId());
			$action->setName(__('Session', __FILE__));
			$action->setType('action');
			$action->setSubType('select');
			$action->setIsVisible(0);
			$action->setOrder(15);
		}
		if ($action->getId() == '' || $action->getConfiguration('listValue') !== $listValue) {
			$action->setConfiguration('listValue', $listValue);
			$action->save();
		}

		$sid = (string) $this->getConfiguration('jcActiveSession', '');
		$this->checkAndUpdateCmd(self::SESSION_INFO_CMD, $this->getSessionName($this->hasSession($sid) ? $sid : ''));
	}

	/** Identifies a layout: config file names, generated config cache, custom data keys */
	public function getConfigKey($sid = null) {
		if ($sid === null) $sid = $this->getSessionId();
		$apiKey = $this->getConfiguration('apiKey');
		return ($sid === '') ? $apiKey : $apiKey . '-' . $sid;
	}

	/**
	 * Equipment of a config key (<apiKey> = default session, <apiKey>-<sid>), with that session
	 * chosen on the object; null if unknown
	 * @return JeedomConnect|null
	 */
	public static function byConfigKey($configKey) {
		$parts = explode('-', (string) $configKey, 2);
		if ($parts[0] == '') return null;
		/** @var JeedomConnect $eqLogic */
		$eqLogic = eqLogic::byLogicalId($parts[0], __CLASS__);
		if (!is_object($eqLogic)) return null;
		$sid = $parts[1] ?? '';
		if (!$eqLogic->hasSession($sid)) return null;
		return $eqLogic->setSession($sid);
	}

	public function getConfigVersion($sid = null) {
		if ($sid === null) $sid = $this->getSessionId();
		foreach ($this->getSessions() as $session) {
			if ($session['id'] === $sid) return $session['version'];
		}
		return 0;
	}

	/** A version higher than $current and than the version of every session */
	public function getNextConfigVersion($current = 0) {
		return max(intval($current), max(array_column($this->getSessions(), 'version')), $this->getExternalVersion()) + 1;
	}

	private function setConfigVersion($version) {
		$sid = $this->getSessionId();
		if ($sid === '') {
			$this->setConfiguration('configVersion', $version);
		} else {
			$stored = $this->getConfiguration('jcSessions', array());
			foreach ($stored as $index => $session) {
				if (($session['id'] ?? null) === $sid) $stored[$index]['version'] = $version;
			}
			$this->setConfiguration('jcSessions', $stored);
		}
		$this->save(true);
	}

	/**
	 * Adds a session: empty layout, or a copy of the session $fromSid (config and custom data)
	 * @return array the new session {id, name, version}
	 */
	public function addSession($name, $fromSid = null) {
		$name = trim((string) $name);
		if ($name === '') throw new Exception(__('Le nom de la session est vide', __FILE__));
		if ($fromSid !== null && !$this->hasSession($fromSid)) {
			throw new Exception(__('Session inconnue', __FILE__) . ' : ' . $fromSid);
		}
		do {
			$sid = strtolower(config::genKey(8));
		} while ($this->hasSession($sid));

		$config = self::$_initialConfig;
		if ($fromSid !== null) {
			$fromConfig = $this->withSession($fromSid, function ($eqLogic) {
				return $eqLogic->getConfig();
			});
			if (is_array($fromConfig)) $config = $fromConfig;
		}
		$version = $this->getNextConfigVersion();
		$config['payload']['configVersion'] = $version;

		$stored = $this->getConfiguration('jcSessions', array());
		if (!is_array($stored)) $stored = array();
		$stored[] = array('id' => $sid, 'name' => $name, 'version' => $version);
		$this->setConfiguration('jcSessions', $stored);
		$this->save(true);

		if ($fromSid !== null) {
			JeedomConnectWidget::copyCustomData($this->getConfigKey($fromSid), array($this->getConfigKey($sid)), false, true);
		}
		$this->withSession($sid, function ($eqLogic) use ($config) {
			$eqLogic->saveConfig($config);
			$eqLogic->getConfig(true, true);
		});
		JCLog::info('Session "' . $name . '" [' . $sid . '] added on ' . $this->getName() . ($fromSid !== null ? ' (copy of "' . $this->getSessionName($fromSid) . '")' : ''));
		$this->sessionsChanged();
		return array('id' => $sid, 'name' => $name, 'version' => $version);
	}

	public function renameSession($sid, $name) {
		$name = trim((string) $name);
		if ($name === '') throw new Exception(__('Le nom de la session est vide', __FILE__));
		if (!$this->hasSession($sid)) throw new Exception(__('Session inconnue', __FILE__) . ' : ' . $sid);
		if ($sid === '') {
			$this->setConfiguration('jcDefaultSessionName', $name);
		} else {
			$stored = $this->getConfiguration('jcSessions', array());
			foreach ($stored as $index => $session) {
				if (($session['id'] ?? null) === $sid) $stored[$index]['name'] = $name;
			}
			$this->setConfiguration('jcSessions', $stored);
		}
		$this->save(true);
		$this->sessionsChanged();
	}

	public function removeSession($sid) {
		if ($sid === '') throw new Exception(__('La session principale ne peut pas être supprimée', __FILE__));
		if (!$this->hasSession($sid)) throw new Exception(__('Session inconnue', __FILE__) . ' : ' . $sid);
		$name = $this->getSessionName($sid);
		self::removeLayoutData($this->getConfiguration('apiKey'), $this->getConfigKey($sid));

		$stored = array_values(array_filter($this->getConfiguration('jcSessions', array()), function ($session) use ($sid) {
			return ($session['id'] ?? null) !== $sid;
		}));
		$this->setConfiguration('jcSessions', $stored);
		if ((string) $this->getConfiguration('jcActiveSession', '') === $sid) {
			$this->setConfiguration('jcActiveSession', '');
		}
		$this->save(true);
		if ($this->_session === $sid) $this->_session = null;
		JCLog::info('Session "' . $name . '" [' . $sid . '] removed from ' . $this->getName());
		$this->sessionsChanged();
	}

	/**
	 * Copies a session (layout, and its custom data if $withCustom) to other equipments, into their
	 * session of the same name (case and spaces ignored), created when they have none.
	 * Without $confirmed nothing is copied when a target already has a session of that name: the
	 * sessions that would be replaced are returned instead ('conflicts').
	 * @return array {conflicts: [label]} or {copied: [label]}
	 */
	public static function copySessionTo($fromConfigKey, $eqIds, $withCustom = false, $confirmed = false) {
		$source = self::byConfigKey($fromConfigKey);
		if (!is_object($source)) throw new Exception(__('Session à copier introuvable', __FILE__));
		$name = $source->getSessionName();
		$key = mb_strtolower(trim($name));

		$targets = array();
		foreach ((array) $eqIds as $eqId) {
			/** @var JeedomConnect $eqLogic */
			$eqLogic = self::byId($eqId);
			if (!is_object($eqLogic) || $eqLogic->getEqType_name() != __CLASS__ || $eqLogic->getId() == $source->getId()) continue;
			$existing = null;
			foreach ($eqLogic->getSessions() as $session) {
				if (mb_strtolower(trim($session['name'])) === $key) {
					$existing = $session['id'];
					break;
				}
			}
			$targets[] = array('eqLogic' => $eqLogic, 'sid' => $existing);
		}

		if (!$confirmed) {
			$conflicts = array();
			foreach ($targets as $target) {
				if ($target['sid'] !== null) $conflicts[] = $target['eqLogic']->getName() . ' > ' . $target['eqLogic']->getSessionName($target['sid']);
			}
			if (count($conflicts) > 0) return array('conflicts' => $conflicts);
		}

		$copied = array();
		foreach ($targets as $target) {
			/** @var JeedomConnect $eqLogic */
			$eqLogic = $target['eqLogic'];
			$sid = $target['sid'];
			if ($sid === null) {
				$added = $eqLogic->addSession($name);
				$sid = $added['id'];
			}
			$toKey = $eqLogic->getConfigKey($sid);
			// the source's custom data replace the target's (keyed by widgetId: they would apply to
			// other widgets); without them, the target keeps its own (same lineage = same widgetIds)
			if ($withCustom) self::removeCustomData($toKey);
			JCLog::info('Copying session "' . $name . '" [' . $fromConfigKey . '] to ' . $eqLogic->getName() . ' [' . $toKey . ']' . ($withCustom ? ' with its custom data' : ''));
			JeedomConnectUtils::copyConfig($fromConfigKey, array($toKey), $withCustom, true);
			$copied[] = $eqLogic->getName() . ' > ' . $eqLogic->getSessionName($sid);
		}
		return array('copied' => $copied);
	}

	private static function removeCustomData($configKey) {
		foreach (config::searchKey('customData::' . $configKey . '::', 'JeedomConnect') as $item) {
			config::remove($item['key'], 'JeedomConnect');
		}
	}

	/** The phone gets the session list with its config: new version of the session it shows */
	private function sessionsChanged() {
		$this->withSession(null, function ($eqLogic) {
			$eqLogic->generateNewConfigVersion('sessions');
		});
		$this->updateSessionCmds();
	}

	/** Files and custom data of one layout (config key) */
	private static function removeLayoutData($apiKey, $configKey) {
		@unlink(self::$_config_dir . $configKey . '.json');
		@unlink(self::$_config_dir . $configKey . '.json.generated');
		@unlink(self::$_backup_dir . $apiKey . '/config-' . $configKey . '.json');
		cache::delete('jcConfig' . $configKey);
		self::removeCustomData($configKey);
	}


	/*     * ********************* Multi-Jeedom (mixed sessions) ************************* */
	/*
	 * A session of this Jeedom (A) can show widgets of another Jeedom (B) the phone is also signed in
	 * to. A's layout holds a reference entry (isRemoteWidget):
	 *   {widgetId, id: null, type: 'remote', name, remote: {source, id, name, widgetType, jeedomName},
	 *    parentId, index}
	 * source = source id of the phone's equipment on B (JeedomConnectUtils::getSourceId), id = the
	 * JeedomConnectWidget id on B. 'id' stays null: many loops match a layout entry by $widget['id'],
	 * an id of B would match an unrelated widget of A. Only the app shows these entries.
	 *
	 * On B, the phone's equipment keeps the widgets of B it shows in a session of another Jeedom
	 * (configuration 'jcExternal' {widgets, version}, SET_EXTERNAL_WIDGETS). A connection opened with
	 * CONNECT {external: true} (configuration 'jcConnectMode') gets the external config
	 * (getExternalConfig: those widgets only, no menu) instead of the session's, and the events of
	 * those widgets only (apiHelper::getPhoneConfig). One connection per equipment: the phone uses B
	 * either as the Jeedom shown or as an external one. See docs/multi-jeedom.md in the app repo.
	 */
	const REMOTE_WIDGET_TYPE = 'remote';
	const MAX_EXTERNAL_WIDGETS = 500;

	public static function isRemoteWidget($widget) {
		return is_array($widget) && ($widget['type'] ?? null) === self::REMOTE_WIDGET_TYPE;
	}

	/**
	 * Reference to a widget of another Jeedom, checked
	 * @return array|null {source, id, name, widgetType, jeedomName}, null if invalid
	 */
	public static function sanitizeRemoteRef($remote) {
		if (!is_array($remote)) return null;
		$source = $remote['source'] ?? null;
		$id = $remote['id'] ?? null;
		if (!is_string($source) || preg_match('/^[a-f0-9]{16}$/', $source) !== 1) return null;
		if (!is_numeric($id) || intval($id) <= 0) return null;
		$text = function ($key) use ($remote) {
			return is_string($remote[$key] ?? null) ? mb_substr($remote[$key], 0, 200) : '';
		};
		return array(
			'source' => $source,
			'id' => intval($id),
			'name' => $text('name'),
			'widgetType' => $text('widgetType'),
			'jeedomName' => $text('jeedomName'),
		);
	}

	/** The phone uses this equipment as an external Jeedom (CONNECT {external: true}) */
	public function isExternalMode() {
		return $this->getConfiguration('jcConnectMode', '') === 'external';
	}

	public function setExternalMode($external) {
		$mode = $external ? 'external' : '';
		if ($this->getConfiguration('jcConnectMode', '') === $mode) return;
		JCLog::info('Connection ' . ($external ? 'as an external Jeedom' : 'as the Jeedom shown') . ' on ' . $this->getName());
		$this->setConfiguration('jcConnectMode', $mode);
		$this->save(true);
	}

	private function getExternalState() {
		$state = $this->getConfiguration('jcExternal', array());
		if (!is_array($state)) $state = array();
		return array(
			'widgets' => is_array($state['widgets'] ?? null) ? array_values(array_map('intval', $state['widgets'])) : array(),
			'version' => intval($state['version'] ?? 0),
			'cameras' => is_array($state['cameras'] ?? null) ? array_values(array_map('intval', $state['cameras'])) : array(),
		);
	}

	/** Widgets of this Jeedom the phone shows in a session of another Jeedom */
	public function getExternalWidgetIds() {
		return $this->getExternalState()['widgets'];
	}

	public function getExternalVersion() {
		return $this->getExternalState()['version'];
	}

	/**
	 * @param array $ids widget ids of this Jeedom; unknown ones are dropped, order kept
	 * @return bool true if the list changed
	 */
	public function setExternalWidgets($ids) {
		$valid = array();
		// the list follows the session shown by the phone: a camera already accepted may come back
		$known = array_merge($this->getExternalState()['cameras'], $this->getExternalWidgetIds());
		foreach (is_array($ids) ? $ids : array() as $id) {
			if (!is_numeric($id) || intval($id) <= 0 || in_array(intval($id), $valid, true)) continue;
			if (empty(JeedomConnectWidget::getConfiguration(intval($id), '', null))) continue;
			if (!$this->canPlaceWidgets(array(array('id' => intval($id))), $known)) {
				JCLog::warning('Widget ' . intval($id) . ' refused to ' . $this->getName() . ': camera that only an administrator can add');
				continue;
			}
			$valid[] = intval($id);
			if (count($valid) >= self::MAX_EXTERNAL_WIDGETS) break;
		}
		if ($valid === $this->getExternalWidgetIds()) return false;
		$this->saveExternalWidgets($valid);
		return true;
	}

	/** New version (unique across the sessions, like theirs) and new external config */
	private function saveExternalWidgets($ids) {
		$version = $this->getNextConfigVersion();
		JCLog::debug('External widgets of ' . $this->getName() . ' : ' . json_encode($ids) . ' -- version ' . $version);
		$cameras = array_filter(array_unique(array_merge($this->getExternalState()['cameras'], $this->getExternalWidgetIds(), $ids)), function ($id) {
			return self::isCamera(JeedomConnectWidget::getConfiguration($id, '', null));
		});
		$this->setConfiguration('jcExternal', array('widgets' => $ids, 'version' => $version, 'cameras' => array_values($cameras)));
		$this->save(true);
		cache::delete('jcExternal' . $this->getConfiguration('apiKey'));
	}

	/*
	 * Multi-Jeedom phase 3: a condition of a layout of another Jeedom (or of a widget of another Jeedom
	 * shown here) can use a command of this Jeedom, written #<source>:<id># in the app. The phone tells
	 * each Jeedom which of its info commands it needs that way (SET_WATCH_CMDS, configuration
	 * 'jcWatchCmds'): they are followed like the layout's own (apiHelper::getPhoneConfig /
	 * getInfoCmdList), whether the phone shows this Jeedom or uses it as an external one.
	 */
	const MAX_WATCH_CMDS = 500;

	/** Info commands of this Jeedom used in conditions of another Jeedom */
	public function getWatchCmds() {
		$ids = $this->getConfiguration('jcWatchCmds', array());
		return is_array($ids) ? array_values(array_map('intval', $ids)) : array();
	}

	/**
	 * @param array $ids info command ids; unknown ones and actions are dropped, order kept
	 * @return array the ids kept
	 */
	public function setWatchCmds($ids) {
		$valid = array();
		foreach (is_array($ids) ? $ids : array() as $id) {
			if (!is_numeric($id) || intval($id) <= 0 || in_array(intval($id), $valid, true)) continue;
			$cmd = cmd::byId(intval($id));
			if (!is_object($cmd) || $cmd->getType() != 'info') continue;
			$valid[] = intval($id);
			if (count($valid) >= self::MAX_WATCH_CMDS) break;
		}
		if ($valid !== $this->getWatchCmds()) {
			JCLog::debug('Commands watched for another Jeedom on ' . $this->getName() . ' : ' . json_encode($valid));
			$this->setConfiguration('jcWatchCmds', $valid);
			$this->save(true);
		}
		return $valid;
	}

	/** A widget of this Jeedom changed: new external config if the phone shows it elsewhere */
	public function checkExternalAndUpdateConfig($widgetId) {
		$ids = $this->getExternalWidgetIds();
		if (!in_array(intval($widgetId), $ids, true)) return;
		$this->saveExternalWidgets($ids);
	}

	/**
	 * Config of an external connection: the external widgets (each with widgetId = its id), the
	 * widgets of the groups among them, no menu, no custom data
	 */
	public function getExternalConfig() {
		$cacheKey = 'jcExternal' . $this->getConfiguration('apiKey');
		$version = $this->getExternalVersion();
		$cached = cache::byKey($cacheKey)->getValue();
		if ($cached != '') {
			$config = json_decode($cached, true);
			if (is_array($config) && ($config['payload']['configVersion'] ?? null) === $version) return $this->addExternalContext($config);
		}
		$entries = array();
		foreach ($this->getExternalWidgetIds() as $index => $id) {
			$entries[] = array('id' => $id, 'widgetId' => $id, 'index' => $index);
		}
		$config = self::$_initialConfig;
		$config['payload']['configVersion'] = $version;
		$config['payload']['external'] = true;
		$config['payload']['widgets'] = array_values(self::enrichWidgetEntries($entries, ''));
		$config['payload']['customData'] = array('widgets' => array());
		$config['payload']['password'] = $this->getConfiguration('pwdAction', null);
		cache::set($cacheKey, json_encode($config));
		return $this->addExternalContext($config);
	}

	/**
	 * What the widgets of an external config need from this Jeedom besides their own configuration,
	 * read at each call (not cached with the widgets): the summaries of the default session (room
	 * widgets) and the names of the objects (the app only knows the object list of the Jeedom shown)
	 * @param array $config
	 * @return array
	 */
	private function addExternalContext($config) {
		$default = $this->getGeneratedConfigFile(false, '');
		$config['payload']['summaries'] = $default['payload']['summaries'] ?? array();
		$names = array();
		foreach (jeeObject::all() as $object) {
			$names[$object->getId()] = $object->getName();
		}
		// always a JSON object, even when the ids would make a list
		$config['payload']['objectNames'] = (object) $names;
		return $config;
	}

	/*     * *********************Méthodes d'instance************************* */

	public function saveConfig($config) {
		if (!is_dir(self::$_config_dir)) {
			mkdir(self::$_config_dir);
		}
		$config_file = self::$_config_dir . $this->getConfigKey() . ".json";
		try {
			JCLog::debug('Saving conf in file : ' . $config_file);
			file_put_contents($config_file, json_encode($config, JSON_PRETTY_PRINT));
		} catch (Exception $e) {
			JCLog::error('Unable to write file : ' . $e->getMessage());
		}
	}

	/**
	 * Widgets of a layout with the configuration of each widget (JeedomConnectWidget), plus the
	 * widgets of the groups that are not placed themselves
	 * @param array $widgets layout entries {id, widgetId, parentId, index}
	 * @param array|string $customData custom data of the layout (moreWidgets)
	 * @param int|null $clockWidgetId weather widget of the header clock, added when it is in no menu
	 * @return array
	 */
	private static function enrichWidgetEntries($widgets, $customData, $clockWidgetId = null) {
		$roomIdList = array();
		$widgetList = array();
		$widgetIdInGroup = array();
		// widgets of groups are added after the last entry (the last entry used to be overwritten
		// when it was not a known widget)
		$maxIndex = empty($widgets) ? -1 : max(array_keys($widgets));
		foreach ($widgets as $key => $widget) {
			// multi-Jeedom: a widget of another Jeedom, shown by the app (see isRemoteWidget)
			if (self::isRemoteWidget($widget)) continue;
			$widgetData = JeedomConnectWidget::getWidgets($widget['id']);
			$widgetId = $widget['widgetId'] ?? '';
			if (empty($widgetData)) {
				// ajax::error('Erreur - pas d\'équipement trouvé');
				JCLog::debug('Erreur - pas de widget trouvé avec l\'id ' . $widget['id']);
			} else {
				$widgetConf = $widgetData[0]['widgetJC'] ?? '';

				foreach ($widgetConf as $key2 => $value2) {
					$widget[$key2] = $value2;
				}
				$widget['id'] = intval($widget['id']);
				$widget['widgetId'] = intval($widgetId);
				array_push($widgetList, $widget['id']);

				if (isset($widget['widgets'])) {
					foreach ($widget['widgets'] as $itemGroup) {
						array_push($widgetIdInGroup, array('id' => $itemGroup['id'], 'parentId' =>  $widget['widgetId']));
					}
				}

				if (isset($widget['moreWidgets'])) {
					foreach ($widget['moreWidgets'] as $itemGroup) {
						array_push($widgetIdInGroup, array('id' => $itemGroup['id'], 'parentId' =>  $widget['widgetId']));
					}
				}

				if (isset($widget['room'])) {
					array_push($roomIdList, $widget['room']);
				}

				foreach ($widget as $item => $value) {
					if (is_array($value) && array_key_exists('subType', $value) && $value['subType'] == 'select') {
						$choices = self::getChoiceData($value['id']);
						$widget[$item]['choices'] = $choices;
					}
				}

				$widgets[$key] = $widget;
			}
		}


		// moreWidgets in customData
		if (!empty($customData)) {
			if (array_key_exists('widgets', $customData)) {
				foreach ($customData['widgets'] as $widgetId => $customWidget) {
					if (isset($customWidget['moreWidgets'])) {
						foreach ($customWidget['moreWidgets'] as $itemGroup) {
							array_push($widgetIdInGroup, array('id' => $itemGroup['id'], 'parentId' =>  $widgetId));
						}
					}
				}
			}
		}

		// far above the ids of the layout entries, and still a 32 bits integer
		if (!empty($clockWidgetId)) array_push($widgetIdInGroup, array('id' => $clockWidgetId, 'parentId' => 19999));

		while (count($widgetIdInGroup) > 0) {
			$moreWidget = array();
			// remove duplicate id
			//$widgetIdInGroup = array_unique($widgetIdInGroup);
			// check if for each widgetId found in a group, the widget itself has his configuration
			// already detailed in the config file, if not, then add it
			foreach ($widgetIdInGroup as $item) {
				if (!in_array($item['id'], $widgetList)) {
					// JCLog::debug( 'the widget ['. $item . '] does not exist in the config file. Adding it.');
					$newWidgetData = JeedomConnectWidget::getWidgets($item['id']);

					if (empty($newWidgetData)) {
						// ajax::error('Erreur - pas d\'équipement trouvé');
					} else {
						$newWidgetConf = $newWidgetData[0]['widgetJC'] ?? '';

						$newWidgetConf['id'] = intval($newWidgetConf['id']);
						$newWidgetConf['index'] = 999999999;
						$newWidgetConf['widgetId'] = (intval($item['parentId']) + 1) * 100000 + $newWidgetConf['id'];

						if (isset($newWidgetConf['room'])) {
							array_push($roomIdList, $newWidgetConf['room']);
						}

						if (isset($newWidgetConf['widgets'])) {
							foreach ($newWidgetConf['widgets'] as $itemWidget) {
								array_push($moreWidget, array('id' => $itemWidget['id'], 'parentId' =>  $newWidgetConf['widgetId']));
							}
						}

						if (isset($newWidgetConf['moreWidgets'])) {
							foreach ($newWidgetConf['moreWidgets'] as $itemWidget) {
								array_push($moreWidget, array('id' => $itemWidget['id'], 'parentId' =>  $newWidgetConf['widgetId']));
							}
						}

						if ($newWidgetConf['type'] == 'choices-list') {
							foreach ($newWidgetConf as $key => $value) {
								if (is_array($value) && key_exists('subType', $value) && $value['subType'] == 'select') {
									$choices = self::getChoiceData($newWidgetConf[$key]['id']);
									$newWidgetConf[$key]['choices'] = $choices;
								}
							}
						}

						$maxIndex = $maxIndex + 1;
						$widgets[$maxIndex] = $newWidgetConf;

						array_push($widgetList, $newWidgetConf['id']);
					}
				}
			}

			if (count($moreWidget) > 0) JCLog::debug('more widgets children to add -- ' . json_encode($moreWidget));
			$widgetIdInGroup = $moreWidget;
		}

		foreach ($widgets as $key => $widget) {
			if (!is_array($widget['actions'] ?? null)) continue;
			foreach ($widget['actions'] as $index => $action) {
				if (($action['action'] ?? '') != 'goToPage' || !isset($action['options']['path'])) continue;
				$widgets[$key]['actions'][$index]['options']['path'] = JeedomConnectUtils::toPagePath($action['options']['path']);
			}
		}
		return $widgets;
	}

	/** weather of the header clock: key read by the apps older than the widget choice => option of the weather widget */
	public static $_clockWeatherKeys = array(
		'condition' => 'statusInfo', 'condition_id' => 'conditionIdInfo', 'temperature' => 'tempInfo',
		'temperature_min' => 'tempMinInfo', 'temperature_max' => 'tempMaxInfo', 'sunrise' => 'sunriseInfo', 'sunset' => 'sunsetInfo'
	);

	/**
	 * Weather of the header clock as sent to the app: the chosen weather widget, with its commands
	 * under the keys of the older apps. A configuration made before that choice (equipment of the
	 * weather plugin, no widgetId) is sent unchanged.
	 * @param array $weather
	 * @param array $widgets enriched widgets of the layout
	 * @return array
	 */
	private static function getClockWeather($weather, $widgets) {
		if (empty($weather['widgetId'])) return $weather;
		foreach ($widgets as $widget) {
			if (($widget['id'] ?? null) != $weather['widgetId'] || ($widget['type'] ?? '') != 'weather') continue;
			$result = array('widgetId' => intval($weather['widgetId']));
			foreach (self::$_clockWeatherKeys as $key => $option) {
				if (!empty($widget[$option]['id'])) $result[$key] = $widget[$option]['id'];
			}
			return $result;
		}
		// removed since
		return array();
	}

	/** a layout read from its file, with its widget list */
	public static function isValidConfig($config) {
		return is_array($config) && is_array($config['payload']['widgets'] ?? null);
	}

	public function getConfig($replace = false, $saveGenerated = false) {

		if ($this->isWidgetMap()) return null;

		if ($this->getConfiguration('apiKey') == null || $this->getConfiguration('apiKey') == '') {
			JCLog::error('¤¤¤¤¤ getConfig for ApiKey EMPTY ! [' . $this->getName() . ']');
			return null;
		}

		$config_file_path = self::$_config_dir . $this->getConfigKey() . ".json";
		if (!file_exists($config_file_path)) {
			JCLog::warning('file ' . $config_file_path . ' does not exist');
			return null;
		}
		$configFile = file_get_contents($config_file_path);
		$jsonConfig = json_decode($configFile, true);
		if (!self::isValidConfig($jsonConfig)) {
			JCLog::error('Unreadable configuration file (no widget list) : ' . $config_file_path . ' [' . $this->getName() . ']');
			return null;
		}

		if (!$replace) {
			JCLog::trace('¤¤¤¤¤ only send the config file without enrichment for apikey ' . $this->getConfiguration('apiKey'));
			return $jsonConfig;
		}

		$customData = $this->getCustomWidget();
		$weather = $jsonConfig['payload']['weather'] ?? array();
		$jsonConfig['payload']['widgets'] = self::enrichWidgetEntries($jsonConfig['payload']['widgets'], $customData, $weather['widgetId'] ?? null);
		$jsonConfig['payload']['weather'] = self::getClockWeather($weather, $jsonConfig['payload']['widgets']);


		//add equipement password
		$pwd = $this->getConfiguration('pwdAction', null);
		$jsonConfig['payload']['password'] = $pwd;

		//add summary details
		/** @var ?array $objSummary */
		$objSummary = config::byKey('object:summary');
		$allSummaries = $jsonConfig['payload']['summaries'] ?? [];
		foreach ($allSummaries as $index => $summary) {
			if (array_key_exists($summary['key'], $objSummary)) {
				$newSummary = $summary;
				$newSummary['calcul'] = $objSummary[$summary['key']]['calcul'];
				$newSummary['unit'] = $objSummary[$summary['key']]['unit'];
				$newSummary['count'] = $objSummary[$summary['key']]['count'];
				$newSummary['allowDisplayZero'] =  $objSummary[$summary['key']]['allowDisplayZero'];
				$newSummary['ignoreIfCmdOlderThan'] =  $objSummary[$summary['key']]['ignoreIfCmdOlderThan'];

				if (array_key_exists('image', $newSummary) && array_key_exists('name', $newSummary['image'])) {
					$newSummary['image']['name'] =  trim($newSummary['image']['name']);
				}

				$jsonConfig['payload']['summaries'][$index] = $newSummary;
			}
		}

		//add customData
		$jsonConfig['payload']['customData'] = $customData == "" ? array('widgets' => array()) : $customData;

		if ($saveGenerated) {
			cache::set('jcConfig' . $this->getConfigKey(), json_encode($jsonConfig));
			file_put_contents($config_file_path . '.generated', json_encode($jsonConfig, JSON_PRETTY_PRINT));
		}

		// $jsonConfig = json_decode($widgetStringFinal, true);
		return $jsonConfig;
	}

	/**
	 * @param string $apiKey
	 * @return array
	 */
	public static function getWidgetConfigContent($apiKey = '') {

		$filePath = self::$_config_dir . $apiKey . '.json';
		JCLog::debug('will check for config file : ' . $filePath);

		if (!file_exists($filePath) || $apiKey == '') {
			throw new Exception("No config file found");
		}

		return json_decode(file_get_contents($filePath), true);
	}

	public function getCustomConf($widgetId, $apiKey = null) {
		if (is_null($apiKey)) $apiKey = $this->getConfigKey();

		return config::byKey('customData::' . $apiKey . '::' . $widgetId, __CLASS__);
	}

	public function removeCustomConf($widgetId, $apiKey = null) {
		if (is_null($apiKey)) $apiKey = $this->getConfigKey();

		return config::remove('customData::' . $apiKey . '::' . $widgetId, __CLASS__);
	}

	public function saveCustomConf($widgetId, $customData, $apiKey = null) {
		if (is_null($apiKey)) $apiKey = $this->getConfigKey();

		return config::save('customData::' . $apiKey . '::' . $widgetId, json_encode($customData), __CLASS__);
	}

	public function updateCustomConf($widgetId, $key, $data, $apiKey = null) {
		if (is_null($apiKey)) $apiKey = $this->getConfigKey();

		$customConf = $this->getCustomConf($widgetId, $apiKey);
		// JCLog::debug(' == custom data ' . json_encode($customConf));

		$customConf[$key] = $data;

		config::save('customData::' . $apiKey . '::' . $widgetId, json_encode($customConf), __CLASS__);
	}


	public function getCustomWidget() {

		$myKey = 'customData::' . $this->getConfigKey() . '::';
		// JCLog::debug( 'looking for config key : ' .  myKey);

		$allCustomData = config::searchKey($myKey, 'JeedomConnect');

		$final = array();
		foreach ($allCustomData as $item) {
			if ($item['value'] == "" || !is_array($item['value']) || !key_exists('widgetId', $item['value'])) {
				JCLog::warning('no widgetId found - skip - ' . json_encode($item));
				continue;
			}
			$final[$item['value']['widgetId']] = $item['value'];
		}

		$result = array("widgets" => $final);
		// JCLog::debug( 'resultat : ' .  json_encode($result));
		return $result;
	}

	/**
	 * Generated config of the session of this object, or of $sid ('' = default session). The session
	 * shown and the session list are added to the payload (not stored: they change without a new
	 * generation of every session).
	 */
	public function getGeneratedConfigFile($forceReload = false, $sid = null) {
		if ($sid !== null) {
			return $this->withSession($sid, function ($eqLogic) use ($forceReload) {
				return $eqLogic->getGeneratedConfigFile($forceReload);
			});
		}
		$config = $this->readGeneratedConfigFile($forceReload);
		if (is_array($config) && isset($config['payload']) && is_array($config['payload'])) {
			$config['payload']['session'] = $this->getSessionId();
			$config['payload']['sessions'] = $this->getSessionsForApp();
		}
		return $config;
	}

	private function readGeneratedConfigFile($forceReload) {

		if ($this->getConfiguration('apiKey') == null || $this->getConfiguration('apiKey') == '') {
			JCLog::error('¤¤¤¤¤ getGeneratedConfigFile for ApiKey EMPTY ! [' . $this->getName() . ']');
			return null;
		}

		$config_file_path = self::$_config_dir . $this->getConfigKey() . ".json.generated";
		if ($forceReload) {
			JCLog::debug('force new config generation');
			$this->getConfig(true, true);
		} else {
			$cacheConf = cache::byKey('jcConfig' . $this->getConfigKey())->getValue();
			if ($cacheConf != '') {
				return json_decode($cacheConf, true);
			}

			if (!file_exists($config_file_path)) {
				JCLog::warning('file ' . $config_file_path . ' does not exist  -- try to generate new one');
				$this->getConfig(true, true);
				// nothing generated from an unreadable configuration
				if (!file_exists($config_file_path)) return null;
			}
		}

		try {
			$configFile = file_get_contents($config_file_path);
			$jsonConfig = json_decode($configFile, true);
			return $jsonConfig;
		} catch (Exception $e) {
			JCLog::error('Unable to generate configuration setting : ' . $e->getMessage());
			return null;
		}
	}

	public function restoreConfigFile() {
		$newConfig = null;
		$apiKey = $this->getConfiguration('apiKey');
		if ($apiKey == '') {
			JCLog::warning('restoreConfigFile - apiKey empty !');
			return $newConfig;
		}

		$configKey = $this->getConfigKey();
		$bkpFile = self::$_backup_dir . $apiKey . '/config-' . $configKey . '.json';
		if (file_exists($bkpFile)) {
			$fileConfigRestore = self::$_config_dir . $configKey . '.json';

			JCLog::debug('trying to restore bkp file from ' . $bkpFile . ' to ' . $fileConfigRestore);
			$configFile = file_get_contents($bkpFile);
			$jsonConfig = json_decode($configFile, true);

			file_put_contents($fileConfigRestore, json_encode($jsonConfig['payload']));

			$newConfig = $this->getGeneratedConfigFile(true);
		}
		return $newConfig;
	}


	public function getGeneratedWidget($widgetId = null, $_force = false, $sid = null) {

		$conf = $this->getGeneratedConfigFile($_force, $sid);

		if (!key_exists('payload', $conf) || !key_exists('widgets', $conf['payload'])) {
			JCLog::warning('bad configuration file, no payload nor widgets');
			return null;
		}

		$widgetsAll = $conf['payload']['widgets'];

		$widgets = array();
		foreach ($widgetsAll as $widget) {

			if ($widgetId != null && $widget['id'] == $widgetId) {
				return $widget;
			}

			$widgets[] =  $widget;
		}

		return $widgets;
	}


	public static function getChoiceData($cmdId) {
		$choice = array();

		$cmd = cmd::byId($cmdId);

		if (!is_object($cmd)) {
			JCLog::warning($cmdId . ' is not a valid cmd Id');
			return $choice;
		}

		$cmdConfig = $cmd->getConfiguration('listValue');

		if ($cmdConfig !=  '') {
			JCLog::trace('value of listValue ' . json_encode($cmdConfig));

			foreach (explode(';', $cmdConfig) as $list) {
				$selectData = explode('|', $list);

				if (count($selectData) == 1) {
					$id = $value = $selectData[0];
				} else {
					$id = $selectData[0];
					$value = $selectData[1];
				}

				$choice_info = array(
					'id' => $id,
					'value' => $value
				);
				array_push($choice, $choice_info);
			}
		}

		JCLog::trace('final choices list => ' . json_encode($choice));
		return $choice;
	}

	public function getWidgetId() {
		$ids = array();

		$conf = $this->getConfig(true);
		if (is_null($conf)) return $ids;

		foreach ($conf['payload']['widgets'] as $item) {
			$ids[] = $item['id'];
		}

		JCLog::debug(' fx  getWidgetId -- result final ' . json_encode($ids));
		return $ids;
	}

	/**
	 * Return the array of the widget specific widgetId (and not the id)
	 *
	 * @return array
	 */
	public function getWidgetWidgetId($from_id = null) {
		$ids = array();
		JCLog::debug(' getWidgetWidgetId looking for id  ' . $from_id);

		$conf = $this->getConfig();
		if (is_null($conf)) return $ids;

		foreach ($conf['payload']['widgets'] as $item) {
			if ($from_id == null || $from_id == $item['id']) {
				$ids[] = $item['widgetId'];
			}
		}

		JCLog::debug(' fx  getWidgetWidgetId -- result final ' . json_encode($ids));
		return $ids;
	}
	public function isWidgetIncluded($widgetId) {

		$conf = $this->getGeneratedConfigFile();
		if (is_null($conf)) return false;

		foreach ($conf['payload']['widgets'] ?? array() as $item) {
			if ($item['id'] == $widgetId) return true;
		}
		return false;
	}

	public function isWidgetIncludedInAnySession($widgetId) {
		foreach ($this->getSessions() as $session) {
			$included = $this->withSession($session['id'], function ($eqLogic) use ($widgetId) {
				return $eqLogic->isWidgetIncluded($widgetId);
			});
			if ($included) return true;
		}
		return false;
	}

	/*
	 * Cameras: a user who isn't an administrator only reaches those of the equipment. The others are not in the
	 * widgets sent to the app, can't be opened, nor placed by the user: an administrator adds them to the equipment.
	 */
	public static $_cameraTypes = array('camera', 'frigate');

	public static function isCamera($conf) {
		return is_array($conf) && in_array($conf['type'] ?? '', self::$_cameraTypes, true);
	}

	/** @return array<string, bool> widgets of every session and those shown in another Jeedom, as keys */
	private function getPlacedWidgetIds() {
		$configs = array();
		$this->forEachSession(function ($eqLogic) use (&$configs) {
			$configs[] = $eqLogic->getGeneratedConfigFile();
		});
		if (count($this->getExternalWidgetIds()) > 0) $configs[] = $this->getExternalConfig();
		$ids = array();
		foreach ($configs as $config) {
			foreach ($config['payload']['widgets'] ?? array() as $widget) {
				if (isset($widget['id'])) $ids[strval($widget['id'])] = true;
			}
		}
		return $ids;
	}

	public function canUseCamera($widgetId) {
		if ($this->isAppAdmin()) return true;
		return is_scalar($widgetId) && isset($this->getPlacedWidgetIds()[strval($widgetId)]);
	}

	/**
	 * Widgets as JeedomConnectWidget::getWidgets gives them, without the cameras out of reach of the user
	 * @param array $widgets
	 * @return array
	 */
	public function withoutOtherCameras($widgets) {
		if ($this->isAppAdmin()) return $widgets;
		$placed = $this->getPlacedWidgetIds();
		return array_values(array_filter($widgets, function ($widget) use ($placed) {
			return !self::isCamera($widget) || isset($placed[strval($widget['id'] ?? '')]);
		}));
	}

	/**
	 * Can the user place these widgets? Not when one of them is, or holds (group, summary, linked widgets), a
	 * camera out of reach.
	 * @param array $entries {id, widgets?, moreWidgets?} each
	 * @param array $known ids of cameras allowed besides those of the equipment
	 */
	public function canPlaceWidgets($entries, $known = array()) {
		if ($this->isAppAdmin()) return true;
		$allowed = $this->getPlacedWidgetIds() + array_fill_keys(array_map('strval', $known), true);
		$seen = array();
		$toCheck = is_array($entries) ? array_values($entries) : array();
		while (count($toCheck) > 0) {
			$entry = array_pop($toCheck);
			if (!is_array($entry)) continue;
			$holders = array($entry);
			$id = $entry['id'] ?? null;
			if (is_scalar($id) && !isset($seen[strval($id)])) {
				$seen[strval($id)] = true;
				$conf = JeedomConnectWidget::getConfiguration($id, '', null);
				if (self::isCamera($conf) && !isset($allowed[strval($id)])) return false;
				if (is_array($conf)) $holders[] = $conf;
			}
			foreach ($holders as $holder) {
				foreach (array('widgets', 'moreWidgets') as $key) {
					if (is_array($holder[$key] ?? null)) array_push($toCheck, ...array_values($holder[$key]));
				}
			}
		}
		return true;
	}

	public static function getWidgetCountByEq($widgetId) {

		$nb = 0;
		$names = array();

		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			if ($eqLogic->isWidgetIncludedInAnySession($widgetId)) {
				$nb++;
				$names[] = $eqLogic->getName();
			}
		}

		return array($nb, $names);
	}

	public function updateConfig() {
		$jsonConfig = $this->getConfig();
		if (is_null($jsonConfig)) return;
		$changed = false;
		$idCounter = $jsonConfig['idCounter'];
		//unique widget id
		foreach ($jsonConfig['payload']['widgets'] as $index => $widget) {
			if (!array_key_exists("widgetId", $widget)) {
				$jsonConfig['payload']['widgets'][$index]['widgetId'] = $idCounter;
				$idCounter++;
				$changed = true;
			}
		}
		//move to new background format
		if (array_key_exists("condImages", $jsonConfig['payload']['background'] ?? array())) {
			$cond = array();
			foreach ($jsonConfig['payload']['background']['condImages'] as $i => $bgCond) {
				array_push($cond, array(
					'index' => $bgCond['index'],
					'condition' => $bgCond['condition'],
					'background' => array(
						'type' => 'image',
						'options' => $bgCond['image']
					)
				));
			}
			$jsonConfig['payload']['background']["condBackgrounds"] = $cond;
			unset($jsonConfig['payload']['background']['condImages']);
			$changed = true;
		}
		if (array_key_exists("image", $jsonConfig['payload']['background'] ?? array())) {
			$jsonConfig['payload']['background']["background"] = array(
				'type' => 'image',
				'options' => $jsonConfig['payload']['background']['image']
			);
			unset($jsonConfig['payload']['background']['image']);
			$changed = true;
		}

		if ($changed) {
			$jsonConfig['idCounter'] = $idCounter;
			$jsonConfig['payload']['widgets'] = array_values($jsonConfig['payload']['widgets']);
			JCLog::info('Config file updated for ' . $this->getName() . ':' . json_encode($jsonConfig));
			$this->saveConfig($jsonConfig);
			$this->generateNewConfigVersion();
		}
	}

	public function saveNotifs($config, $sendToApp = true) {
		//update channels
		$data = array(
			"type" => "SET_NOTIFS_CONFIG",
			"payload" => $config
		);


		if (!is_dir(self::$_notif_dir)) {
			mkdir(self::$_notif_dir);
		}
		$config_file = self::$_notif_dir . $this->getConfiguration('apiKey') . ".json";
		file_put_contents($config_file, json_encode($config));
		if ($sendToApp) {
			$this->sendNotif('defaultNotif', $data);
		}

		//Update cmds
		foreach ($config['notifs'] as $notif) {
			$this->addCmd($notif);
		}
		//Remove unused cmds
		foreach (cmd::byEqLogicId($this->getId()) as $cmd) {
			if (strpos(strtolower($cmd->getLogicalId()), 'notif') !== false) {
				$remove = true;
				foreach ($config['notifs'] as $notif) {
					if ($cmd->getLogicalId() == $notif['id'] || strpos(strtolower($cmd->getLogicalId()), 'notifall') !== false) {
						$remove = false;
						break;
					}
				}
				if ($remove) {
					JCLog::debug('remove cmd ' . $cmd->getName());
					$cmd->remove();
				}
			}
		}
	}

	public function addCmd($notif) {
		try {
			$cmdNotif = $this->getCmd(null, $notif['id']);
			if (!is_object($cmdNotif)) {
				JCLog::debug('add new cmd ' . $notif['name']);
				$cmdNotif = new JeedomConnectCmd();
			}
			$cmdNotif->setLogicalId($notif['id']);
			$cmdNotif->setName(__($notif['name'], __FILE__));
			$cmdNotif->setOrder(0);
			$cmdNotif->setEqLogic_id($this->getId());
			$cmdNotif->setDisplay('generic_type', 'GENERIC_ACTION');
			$cmdNotif->setType('action');
			$cmdNotif->setSubType('message');
			$cmdNotif->setIsVisible(1);
			$cmdNotif->setDisplay('title_placeholder', __('Titre/Options', __FILE__));

			$cmdNotif->save();
		} catch (Exception $e) {
			JCLog::error('Notif creation error ' . $e->getMessage());
		}
	}

	public static function fixNotif() {
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$change = false;
			$config_file = self::$_notif_dir . $eqLogic->getConfiguration('apiKey') . ".json";
			if (!file_exists($config_file)) continue;

			$config = json_decode(file_get_contents($config_file), true);
			// JCLog::debug('FIX NOTIF // config ' . json_encode($config));
			$idCounter = $config['idCounter'];

			//Update cmds
			foreach ($config['notifs'] as $key => $notif) {
				if (!key_exists('id', $notif) || $notif['id'] == '') {
					$change = true;

					JCLog::debug('Notif Id not found : ' . json_encode($notif));
					$newId = 'notif-' . $idCounter;
					$config['notifs'][$key]['id'] = $newId;
					$idCounter++;

					/** @var cmd $cmdNotif */
					$cmdNotif = cmd::byEqLogicIdCmdName($eqLogic->getId(), $notif['name']);
					// if cmd is an object as an action/msg and logicalId is null, then it's the same cmd 
					// --> update the logicalId with the new id set
					if (
						is_object($cmdNotif) &&
						$cmdNotif->getType() == 'action' &&
						$cmdNotif->getSubType() == 'message' &&
						is_null($cmdNotif->getLogicalId())
					) {
						try {
							JCLog::debug('updating cmd with empty logicalId => ' . json_encode(utils::o2a($cmdNotif)));
							$cmdNotif->setLogicalId($newId);
							$cmdNotif->save();
						} catch (Exception $e) {
							JCLog::error('Notif error ' . $e->getMessage());
						}
					} else {
						JCLog::debug('cmd already OK');
					}
				}
			}

			if ($change) {
				$config['idCounter'] = $idCounter;
				file_put_contents($config_file, json_encode($config));

				$data = array(
					"type" => "SET_NOTIFS_CONFIG",
					"payload" => $config
				);

				$eqLogic->sendNotif('defaultNotif', $data);
			}
		}
		config::save('fix::notifID', 'done', 'JeedomConnect');
		JCLog::debug('END fixNotif');
	}

	public static function fixNotifCmdDummy() {
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {

			// remove bad cmd named '{'
			/** @var cmd $cmdDummy */
			$cmdDummy = cmd::byEqLogicIdAndLogicalId($eqLogic->getId(), '{');
			if (is_object($cmdDummy)) $cmdDummy->remove();
		}
		config::save('fix::notifCmdDummy', 'done', 'JeedomConnect');
		JCLog::debug('END fixNotifCmdDummy');
	}

	public function getNotifs() {
		$config_file = self::$_notif_dir . $this->getConfiguration('apiKey') . ".json";
		if (!file_exists($config_file)) {
			$this->saveNotifs(self::$_notifConfig);
		}
		$config = file_get_contents($config_file);
		return json_decode($config, true);
	}

	public function generateQRCode() {
		if (!is_dir(self::$_qr_dir)) {
			mkdir(self::$_qr_dir);
		}
		$user = user::byId($this->getConfiguration('userId'));
		if ($user == null) {
			// $user = user::all()[0];
			// $this->setConfiguration('userId', $user->getId());
			// $this->save(true);  //save manquant ! info non persistée
			JCLog::error('Aucun utilisateur sélectionné sur [' . $this->getName() . ']');
		}

		$connectData = array(
			'useWs' => $this->getConfiguration('useWs', 0),
			'polling' => $this->getConfiguration('polling', 0),
			'eqName' => $this->getName(),
			'userName' => $user ? $user->getLogin() : null,
			'httpUrl' => config::byKey('httpUrl', 'JeedomConnect', network::getNetworkAccess('external')),
			'internalHttpUrl' => config::byKey('internHttpUrl', 'JeedomConnect', network::getNetworkAccess('internal')),
			'wsAddress' => config::byKey('wsAddress', 'JeedomConnect', 'ws://' . config::byKey('externalAddr') . ':8090'),
			'internalWsAddress' => config::byKey('internWsAddress', 'JeedomConnect', 'ws://' . config::byKey('internalAddr', 'core', 'localhost') . ':8090'),
			'apiKey' => $this->getConfiguration('apiKey'),
			'userHash' => $user ? $user->getHash() : null,
		);

		$dataFree = JeedomConnectUtils::hideSensitiveData(json_encode($connectData), 'send');
		JCLog::debug('Generate qrcode with data ' . $dataFree);

		require_once dirname(__FILE__) . '/../php/phpqrcode.php';
		try {
			$filepath = self::$_qr_dir . $this->getConfiguration('apiKey') . '.png';
			QRcode::png(json_encode($connectData), $filepath);

			if (config::byKey('withQrCode', 'JeedomConnect', true)) {
				// Start DRAWING LOGO IN QRCODE
				$QR = imagecreatefrompng($filepath);

				// START TO DRAW THE IMAGE ON THE QR CODE
				$logopath = __DIR__ . '/../../data/img/JeedomConnect_icon2.webp';
				$logo = imagecreatefromstring(file_get_contents($logopath));
				$QR_width = imagesx($QR);
				$QR_height = imagesy($QR);

				$logo_width = imagesx($logo);
				$logo_height = imagesy($logo);

				// Scale logo to fit in the QR Code
				$logo_qr_width = $QR_width / 5;
				$scale = $logo_width / $logo_qr_width;
				$logo_qr_height = $logo_height / $scale;

				imagecopyresampled($QR, $logo, $QR_width / 2.5, $QR_height / 2.5, 0, 0, $logo_qr_width, $logo_qr_height, $logo_width, $logo_height);

				// Save QR code again, but with logo on it
				imagepng($QR, $filepath);

				//------------------------------------
				////// ADD EQUIPMENT NAME TO THE QR CODE
				//------------------------------------

				// Create Image From Existing File
				$jpg_image = imagecreatefrompng($filepath);
				$orig_width = imagesx($jpg_image);
				$orig_height = imagesy($jpg_image);

				// Create your canvas containing both image and text
				$canvas = imagecreatetruecolor($orig_width, ($orig_height + 40));
				// Allocate A Color For The background
				$bcolor = imagecolorallocate($canvas, 255, 255, 255);
				// Add background colour into the canvas
				imagefilledrectangle($canvas, 0, 0, $orig_width, ($orig_height + 40), $bcolor);

				// Save image to the new canvas
				imagecopyresampled($canvas, $jpg_image, 0, 0, 0, 0, $orig_width, $orig_height, $orig_width, $orig_height);

				// Set Path to Font File
				$font_path = realpath(dirname(__FILE__)) . '/../../resources/arial.ttf';

				// Set Text to Be Printed On Image
				$text = $this->getName();

				// Allocate A Color For The Text
				$color = imagecolorallocate($canvas, 0, 0, 0);

				// Print Text On Image
				imagettftext($canvas,  16, 0, 10, $orig_height + 15, $color, $font_path, $text);

				imagepng($canvas, $filepath);
			}
		} catch (Exception $e) {
			JCLog::error('Unable to generate a QR code : ' . $e->getMessage());
		}
	}

	public function registerDevice($id, $name) {
		// what waited for the former one
		if ($this->getConfiguration('deviceId') != $id) JeedomConnectComputer::clear($this->getLogicalId());
		$this->setConfiguration('deviceId', $id);
		$this->setConfiguration('deviceName', $name);
		$this->save(true);
	}

	public function removeDevice() {
		$this->setConfiguration('deviceId', '');
		$this->setConfiguration('deviceName', '');
		$this->setConfiguration('platformOs', '');
		$this->setConfiguration('connectedUserId', null);
		$this->save(true);
	}

	public function registerToken($token) {
		$this->setConfiguration('token', $token);
		$this->save(true);
	}

	/** Windows, Mac, Linux */
	public function isComputer() {
		return JeedomConnectComputer::isComputer($this->getConfiguration('platformOs'));
	}

	/**
	 * Action done by the app: by its connection, else by a push (Android), else kept a few minutes (computer).
	 *
	 * @param array $payload
	 * @param cmd $cmd
	 * @param boolean $pushOnly never by the connection of a phone
	 */
	public function sendAction($payload, $cmd, $pushOnly = false) {
		if ($this->isComputer()) {
			JeedomConnectComputer::add($this, 'ACTIONS', $payload);
		} elseif (!$pushOnly && $this->isConnected()) {
			JeedomConnectActions::addAction($payload, $this->getLogicalId());
		} elseif ($this->getConfiguration('platformOs') == 'android') {
			$this->sendNotif($cmd->getLogicalId(), array('type' => 'ACTIONS', 'payload' => $payload), $cmd->getId());
		}
	}

	public function sendNotif($notifId, $data, $cmdId = null) {
		$isComputer = $this->isComputer();
		if ($isComputer && $data["type"] != "DISPLAY_NOTIF") {
			JeedomConnectComputer::add($this, $data["type"], $data["payload"]);
			return;
		}

		$hasPhone = !$isComputer && $this->getConfiguration('token') != null;
		$hasCar = JeedomConnectCar::hasCarTokens($this);
		if (!$hasPhone && !$hasCar && !$isComputer) {
			JCLog::info("No token defined. Please connect your device first");
			return;
		}

		// not needed by a computer
		$binPath = ($isComputer && !$hasCar) ? '' : self::getSendNotifBinPath();
		if (!$isComputer && !file_exists($binPath)) {
			throw new Exception("Impossible d'envoyer des notifications - bin introuvable");
		}

		$postData = array(
			'to' => $this->getConfiguration('token')
		);
		if ($this->getConfiguration('platformOs') == 'android') {
			$postData['priority'] = 'high';
		}

		foreach ($this->getNotifs()['notifs'] as $notif) {
			if ($notif['id'] == $notifId) {
				unset($notif['name']);
				// JCLog::info(" add notif setup data // BEFORE ==> " . json_encode($notif));
				if (key_exists('actions', $notif)) {
					foreach ($notif['actions'] as $key => $value) {
						$value['name'] = str_replace("'", "&#039;", $value['name']);
						$notif['actions'][$key] = $value;
					}
				}
				// JCLog::info(" add notif setup data // AFTER ==> " . json_encode($notif));
				$data["payload"] = array_merge($data["payload"], $notif);
			}
		}
		$data["payload"]["time"] = time();
		// multi-Jeedom: which equipment (so which Jeedom) the message comes from, see getSourceId
		$data["payload"]["jcSource"] = JeedomConnectUtils::getSourceId($this);
		if ($data["type"] == "DISPLAY_NOTIF") {
			$data = JeedomConnectUtils::getNotifData($data, $this);
		}
		$postData["data"] = $data;

		// Android Automotive apps signed in with this equipment: notifications marked "Dans la voiture"
		if ($data["type"] == "DISPLAY_NOTIF" && !empty($data["payload"]["car"]) && $hasCar && file_exists($binPath)) {
			if (!is_executable($binPath)) {
				chmod($binPath, 0555);
			}
			JeedomConnectCar::sendNotif($this, $binPath, $data);
		}
		if ($isComputer) {
			JCLog::info("Notification for the computer " . (is_null($cmdId) ? '' : "to [" . $cmdId . "] ") . json_encode($data));
			JeedomConnectComputer::add($this, $data["type"], $data["payload"]);
			return;
		}
		if (!$hasPhone) {
			JCLog::info("No phone token defined, notification only sent to the car");
			return;
		}

		$platformOs = $this->getConfiguration('platformOs');
		// messages for the app itself: nothing shown on the iPhone (sendNotif bin vNotif_3; the older
		// one takes any value other than 'android' for 'ios')
		$isInternal = in_array($data["type"], array('SET_NOTIFS_CONFIG', 'ASK_ALREADY_ANSWERED'))
			|| ($data["type"] == 'DISPLAY_NOTIF' && ($data["payload"]["message"] ?? null) === 'cancel');
		if ($platformOs == 'ios' && $isInternal) {
			$platformOs = 'ios-silent';
		}

		if ($this->getConfiguration('platformOs') == 'ios' && $data["type"] == "DISPLAY_NOTIF") {
			// JCLog::info("on passe chez ios");
			$postData["data"]["payload"]["display_options"] = JeedomConnectUtils::getIosPostData($data);
		}

		if (!is_executable($binPath)) {
			chmod($binPath, 0555);
		}

		$cmd = self::getSendNotifCmd($binPath, $postData['to'], $platformOs, $data["type"], $postData["data"]["payload"]);
		$cmdIdInfo = is_null($cmdId) ? '' : "to [" . $cmdId . "] ";
		// JCLog::info("Send notification " . $cmdIdInfo . "with data " . json_encode($postData));
		JCLog::info("Send notification " . $cmdIdInfo . "with data " . json_encode($postData["data"]));

		$output = shell_exec($cmd);
		$outputJson = preg_replace('/.*response:( )/', '', $output);

		if (is_json($outputJson)) {
			JCLog::debug("JSON OUTPUT : " . json_encode($outputJson));
			$outputJson = json_decode($outputJson, true);
			$SuccessCount = $outputJson['SuccessCount'] ?? null;
			JCLog::debug("   -- SuccessCount : " . json_encode($SuccessCount));
			$FailureCount = $outputJson['FailureCount'] ?? null;
			JCLog::debug("   -- FailureCount : " . json_encode($FailureCount));
			$Responses = $outputJson['Responses'] ?? array();
			JCLog::debug("   -- Responses : ");
			foreach ($Responses as $item) {
				JCLog::debug("       " . json_encode($item));
			}
			if ($SuccessCount != 1 || $FailureCount != 0) {
				JCLog::error("Erreur détectée sur le dernier envoi de notification => " . json_encode($outputJson));
			}
		} else {
			JCLog::warning("L'envoi de la notification ne peut pas être vérifiée : >" . $output . "<");
		}

		if (is_null($output) || empty($output)) {
			JCLog::error("Error while sending notification");
		}
	}

	/**
	 * Command line of the sendNotif binary. The token and the platform come from the app: every value is escaped.
	 * json_encode without JSON_UNESCAPED_UNICODE: escapeshellarg drops the accents when the server has no UTF-8 locale
	 */
	public static function getSendNotifCmd($binPath, $token, $platformOs, $type, $payload) {
		return escapeshellarg($binPath)
			. ' -token=' . escapeshellarg(strval($token))
			. ' -os=' . escapeshellarg(strval($platformOs))
			. ' -type=' . escapeshellarg(strval($type))
			. ' -payload=' . escapeshellarg(strval(json_encode($payload, JSON_HEX_APOS)))
			. ' 2>&1';
	}

	public static function getNotifBinVersion() {

		$pluginInfo = self::getPluginInfo();

		$version = 'tag_notifBin_stable'; // single channel since 1.31.0
		$tag = $pluginInfo[$version] ?? 'unknown';


		return array($tag, $version);
	}
	public static function getSendNotifBinPath() {
		$filename = self::getSendNotifBin();
		JCLog::trace('notif bin type >> ' . $filename);

		list($tag, $version) = self::getNotifBinVersion();
		if ($tag == 'unknown') throw new Exception("Version notification non disponible => " . $version);

		$destination_dir = realpath(self::$_notif_bin_dir) . '/' . $tag . '_' . $filename;
		return $destination_dir;
	}

	public static function getSendNotifBin() {

		switch (php_uname("m")) {
			case "x86_64":
				$sendBin = "sendNotif_x64";
				break;
			case "armv7l":
				$sendBin = "sendNotif_arm";
				break;
			case "aarch64":
				$sendBin = "sendNotif_arm64";
				break;
			case "i686":
				$sendBin = "sendNotif_x32";
				break;
			default:
				JCLog::error("Error while detecting system architecture. " . php_uname("m") . " detected");
				throw new Exception("Error while detecting system architecture. " . php_uname("m") . " detected");
		}
		return $sendBin;
	}

	public function addGeofenceCmd($geofence) {
		JCLog::debug("Add or update geofence cmd : " . json_encode($geofence));

		$geofenceCmd = cmd::byEqLogicIdAndLogicalId($this->getId(), 'geofence_' . $geofence['identifier']);
		$isNew = !is_object($geofenceCmd);
		if ($isNew) {
			$geofenceCmd = new JeedomConnectCmd();
			$geofenceCmd->setLogicalId('geofence_' . $geofence['identifier']);
			$geofenceCmd->setEqLogic_id($this->getId());
			$geofenceCmd->setType('info');
			$geofenceCmd->setSubType('binary');
			$geofenceCmd->setIsVisible(1);
		}
		$hasMoved = false;
		foreach (array('latitude', 'longitude', 'radius') as $key) {
			if ($geofenceCmd->getConfiguration($key) != $geofence[$key]) $hasMoved = true;
			$geofenceCmd->setConfiguration($key, $geofence[$key]);
		}
		$geofenceCmd->setName(__($geofence['extras']['name'], __FILE__));
		$geofenceCmd->save();

		if (!$isNew && !$hasMoved) return;

		// state of this zone only, from the last known position (the phone also sends an ENTER event
		// when a zone is added around it)
		$positionCmd = $this->getCmd(null, 'position');
		$position = is_object($positionCmd) ? explode(',', (string) $positionCmd->execCmd()) : array();
		$state = 0;
		if (count($position) >= 2 && is_numeric($position[0]) && is_numeric($position[1])) {
			$dist = JeedomConnectUtils::getDistance($position[0], $position[1], $geofence['latitude'], $geofence['longitude']);
			$state = ($dist < $geofence['radius']) ? 1 : 0;
		} elseif (!$isNew) {
			return;
		}
		if ($geofenceCmd->execCmd() !== $state) $geofenceCmd->event($state);
	}

	public function removeGeofenceCmd($geofence) {
		JCLog::debug("Remove geofence cmd : " . json_encode($geofence));

		$geofenceCmd = cmd::byEqLogicIdAndLogicalId($this->getId(), 'geofence_' . $geofence['identifier']);
		if (is_object($geofenceCmd)) {
			$geofenceCmd->remove();
		}
	}

	/**
	 * Location sent by the phone (GEOLOC). Every position received goes into the history of its command
	 * (if historized; activity, battery and current zone : their changes only), but the commands and the
	 * zones only follow what really is the current position :
	 *  - position already old when the phone recorded it (cached by the system, the SDK may send it when
	 *    the app is started in background), older than the last one applied, or not accurate enough :
	 *    history only
	 *  - position delivered late (no network) : last known position, so the commands are updated, but
	 *    without triggering anything, and the zones don't change
	 * A zone event (ENTER / EXIT) is applied to its zone whatever the quality of the position sent with it,
	 * except an EXIT whose position (unless outdated) is still inside the zone : history only.
	 *
	 * @param array $param
	 * @return void
	 */
	public function setLocation($param) {
		$coords = $param['coords'] ?? array();
		if (!isset($coords['latitude']) || !isset($coords['longitude'])) {
			JCLog::debug("[GeoLoc] no coordinates received");
			return;
		}

		$now = time();
		list($fixTs, $recordedTs) = self::getLocationTimes($param, $now);

		$activity = $param['activity']['type'] ?? '';
		$level = $param['battery']['level'] ?? -1;
		$accuracy = $coords['accuracy'] ?? 0;
		$lat = $coords['latitude'];
		$lgt = $coords['longitude'];

		$lastTs = intval($this->getCache('geolocPositionTs', 0));
		$isAccurate = $accuracy < 50 || ($activity == 'in_vehicle' && $accuracy < 400);
		$isLate = ($now - $fixTs) > self::GEOLOC_MAX_AGE;

		$rejected = null;
		if (($recordedTs - $fixTs) > self::GEOLOC_MAX_AGE) {
			$rejected = 'already ' . ($recordedTs - $fixTs) . 's old when recorded';
		} elseif ($fixTs < $lastTs) {
			$rejected = 'older than the last position (' . date('Y-m-d H:i:s', $lastTs) . ')';
		}
		$isOutdated = !is_null($rejected);
		if (!$isOutdated && !$isAccurate) $rejected = 'not accurate enough (' . $accuracy . 'm)';

		$mode = !is_null($rejected) ? 'history' : ($isLate ? 'silent' : 'event');
		if ($mode == 'history') {
			JCLog::debug('[GeoLoc] position of ' . date('Y-m-d H:i:s', $fixTs) . ' not applied : ' . $rejected);
		} elseif ($mode == 'silent') {
			JCLog::debug('[GeoLoc] position of ' . date('Y-m-d H:i:s', $fixTs) . ' received ' . ($now - $fixTs) . 's later : zones not updated');
		}

		// position & distance
		$info = $lat . "," . $lgt;
		if ($this->getConfiguration('addAltitude', false)) {
			$info .= "," . ($coords['altitude'] ?? '');
			$info .= "," . $activity;
			$info .= "," . $level * 100;
		}
		$this->setLocationCmd('position', $info, $fixTs, $mode);
		$this->setLocationCmd('distance', JeedomConnectUtils::getDistance($lat, $lgt), $fixTs, $mode);
		if ($mode != 'history') $this->setCache('geolocPositionTs', $fixTs);

		// zones
		$geofence = $param['geofence'] ?? null;
		if (!is_array($geofence) || !in_array($geofence['action'] ?? '', array('ENTER', 'EXIT'))) $geofence = null;
		if (!is_null($geofence)) {
			$eventTs = self::getTimestamp($geofence['timestamp'] ?? null) ?: $recordedTs;
			$geofence['ts'] = min($eventTs, $now);
		}
		// an EXIT is checked against its position : the accuracy as margin, none if not accurate (the position
		// must at least be outside the radius), not checked if the position is outdated
		$exitMargin = $isOutdated ? null : ($isAccurate ? $accuracy : 0);
		$this->setZones($lat, $lgt, $exitMargin, $fixTs, $mode == 'event', $geofence);

		// activity & battery : don't depend on the accuracy of the position
		$mode = $isOutdated ? 'history' : ($isLate ? 'silent' : 'event');
		if ($activity != '') $this->setLocationCmd('activity', $activity, $fixTs, $mode, true);
		if ($level > -1) $this->setLocationCmd('battery', $level * 100, $fixTs, $mode, true);
	}

	/**
	 * Updates an info command only if its value changes. cmd::event() adds a point to the history for a
	 * repeated value too, and checkAndUpdateCmd() takes an empty value for a new one each time (scenarios
	 * triggered). A command set to repeat its values in Jeedom still does.
	 *
	 * @param string $logicalId
	 * @param mixed $value
	 * @param string|null $date time of the value, null = now
	 * @return void
	 */
	public function updateOnChange($logicalId, $value, $date = null) {
		$cmd = $this->getCmd('info', $logicalId);
		if (!is_object($cmd) || $this->getIsEnable() == 0) return;

		$isSame = (string) $cmd->execCmd() === (string) $cmd->formatValue($value);
		if (!$isSame || $cmd->getConfiguration('repeatEventManagement', 'never') == 'always') {
			$cmd->event($value, $date);
			return;
		}
		$date = $date ?? date('Y-m-d H:i:s');
		$cmd->setCache('collectDate', $date);
		$this->setStatus(array('lastCommunication' => $date, 'timeout' => 0));
	}

	/**
	 * @param mixed $value ISO date or milliseconds
	 * @return int seconds, 0 if unknown
	 */
	private static function getTimestamp($value) {
		if (is_numeric($value)) return intval($value / 1000);
		return is_string($value) ? intval(strtotime($value)) : 0;
	}

	/**
	 * @param array $param
	 * @param int $now
	 * @return array time of the GPS fix, time when the phone recorded it (never in the future)
	 */
	private static function getLocationTimes($param, $now) {
		$meta = $param['timestampMeta'] ?? array();
		$systemTs = self::getTimestamp($meta['systemTime'] ?? null);
		$recordedTs = $systemTs ?: self::getTimestamp($param['recorded_at'] ?? null);

		// Android : age on the monotonic clock, the time given by the GPS chip is wrong on some devices
		$elapsed = $meta['elapsedRealtime'] ?? 0;
		$systemElapsed = $meta['systemClockElapsedRealtime'] ?? 0;
		if ($systemTs && $elapsed > 0 && $systemElapsed >= $elapsed) {
			$fixTs = $systemTs - intval(($systemElapsed - $elapsed) / 1000);
		} else {
			$fixTs = self::getTimestamp($param['timestamp'] ?? null) ?: ($recordedTs ?: $now);
		}
		return array(min($fixTs, $now), min($recordedTs ?: $fixTs, $now));
	}

	/**
	 * @param string $logicalId
	 * @param mixed $value
	 * @param int $ts time of the value
	 * @param string $mode event = normal update, silent = no scenario / listener triggered, history = history only
	 * @param bool $onlyChanges the history only holds the changes. A value older than the current one is then
	 *  left out: it would be read as the state until the next change
	 * @return void
	 */
	private function setLocationCmd($logicalId, $value, $ts, $mode, $onlyChanges = false) {
		$cmd = $this->getCmd(null, $logicalId);
		if (!is_object($cmd)) return;

		$date = date('Y-m-d H:i:s', $ts);
		if ($mode == 'event') {
			$onlyChanges ? $this->updateOnChange($logicalId, $value, $date) : $cmd->event($value, $date);
			return;
		}

		if (!$onlyChanges) $cmd->addHistoryValue($value, $date);
		if ($mode != 'silent') return;

		$current = $cmd->execCmd();
		$lastDate = $cmd->getCollectDate();
		if ($current !== '' && $lastDate != '' && strtotime($lastDate) > $ts) return; // updated since, e.g. battery
		if ($onlyChanges && (string) $current !== (string) $cmd->formatValue($value)) $cmd->addHistoryValue($value, $date);

		$valueDate = ($current == $value) ? $cmd->getValueDate() : $date;
		$cmd->setCache(array('value' => $value, 'collectDate' => $date, 'valueDate' => $valueDate));
		event::add('cmd::update', array(
			'cmd_id' => $cmd->getId(),
			'value' => $value,
			'display_value' => $value,
			'unit' => $cmd->getUnite(),
			'raw_unit' => $cmd->getUnite(),
			'valueDate' => $valueDate,
			'collectDate' => $date
		));
	}

	/**
	 * @param float $lat
	 * @param float $lgt
	 * @param float|null $exitMargin an EXIT isn't applied if the position is inside the zone by more than this, null = not checked
	 * @param int $fixTs
	 * @param bool $usePosition false = the position says nothing about the zones (old, late, not accurate)
	 * @param array|null $geofence zone event : identifier, action, ts
	 * @return void
	 */
	private function setZones($lat, $lgt, $exitMargin, $fixTs, $usePosition, $geofence) {
		if (!$usePosition && is_null($geofence)) return;
		JCLog::debug("[setZones] " . $lat . ' -- ' . $lgt . (is_null($geofence) ? '' : ' // ' . $geofence['action'] . ' ' . $geofence['identifier']));

		$zonesTs = intval($this->getCache('geolocZonesTs', 0));
		$zoneFound = null;
		$updated = $usePosition;
		foreach ($this->getCmd('info') as $cmd) {
			if (strpos(strtolower($cmd->getLogicalId()), 'geofence') === false) continue;

			$dist = JeedomConnectUtils::getDistance($lat, $lgt, $cmd->getConfiguration('latitude'), $cmd->getConfiguration('longitude'));
			$radius = $cmd->getConfiguration('radius');
			JCLog::trace("  -- testing " . $cmd->getName() . ' --> distance = ' . $dist . ' // radius : ' . $radius);
			$zoneTs = intval($cmd->getCache('geolocTs', 0)); // last event applied to this zone
			$eventDone = false;

			if (!is_null($geofence) && $cmd->getLogicalId() == 'geofence_' . $geofence['identifier']) {
				$state = ($geofence['action'] == 'ENTER') ? 1 : 0;
				$date = date('Y-m-d H:i:s', $geofence['ts']);
				if ($geofence['ts'] < max($zonesTs, $zoneTs)) {
					JCLog::debug("[GeoLoc] " . $geofence['action'] . ' of ' . $date . ' not applied to ' . $cmd->getName() . ' : older than its current state');
					$cmd->addHistoryValue($state, $date);
				} elseif ($state == 0 && !is_null($exitMargin) && ($dist + $exitMargin) < $radius) {
					JCLog::debug("[GeoLoc] EXIT of " . $date . ' not applied to ' . $cmd->getName() . ' : the position is inside');
					$cmd->addHistoryValue($state, $date);
				} else {
					JCLog::debug("Set " . $state . " for geofence " . $cmd->getName() . ' (' . $geofence['action'] . ' event)');
					$cmd->setCache('geolocTs', $geofence['ts']);
					$cmd->event($state, $date);
					$eventDone = true;
					$updated = true;
				}
			}

			if (!$eventDone && $usePosition && $fixTs >= $zoneTs) {
				$state = ($dist < $radius) ? 1 : 0;
				if ($cmd->execCmd() !== $state) {
					JCLog::debug("Set " . $state . " for geofence " . $cmd->getName());
					$cmd->event($state, date('Y-m-d H:i:s', $fixTs));
				}
			}

			if ($cmd->execCmd() == 1) {
				$zoneFound = $cmd->getName();
				JCLog::debug("Zone found : " . $zoneFound);
			}
		}
		if ($usePosition) $this->setCache('geolocZonesTs', $fixTs);
		if (!$updated) return;

		$this->updateOnChange('currentGeolocTxt', $zoneFound ?? __('Hors zone', __FILE__));
	}

	public function preInsert() {
		if ($this->isWidgetMap()) return;

		if ($this->getConfiguration('apiKey') == '') {
			$this->setConfiguration('apiKey', JeedomConnectUtils::generateApiKey());
			$this->setLogicalId($this->getConfiguration('apiKey'));
			$this->generateQRCode();
		}

		$this->setConfiguration('volume', 'all');
		$this->setIsEnable(1);
	}

	public function postInsert() {
		if ($this->isWidgetMap()) return;

		$this->setIsEnable(1);
		if ($this->getConfiguration('configVersion') == '') {
			$this->setConfiguration('configVersion', 0);
		}
		$this->save(true);

		$this->saveConfig(self::$_initialConfig);
		$this->saveNotifs(self::$_notifConfig);
	}

	public function preSave() {
	}

	public function postSave() {
		if ($this->isWidgetMap()) return;

		if ($this->getConfiguration('qrRefresh')) {
			$this->generateQRCode();
			$this->setConfiguration('qrRefresh',  0);
			$this->save(true);
		}

		if ($this->getConfiguration('pwdChanged') == 'true') {
			JCLog::debug(' saving new conf after password changed');
			$this->setConfiguration('pwdChanged',  'false');
			$this->save(true);

			// the password is in the generated config of every session
			$this->forEachSession(function ($eqLogic) {
				$eqLogic->generateNewConfigVersion('password');
			});
		}

		if ($this->getConfiguration('hideBattery')) {
			// JCLog::debug( 'hiding battery : -2');
			$this->batteryStatus(100); //force 100 to remove any ongoing warning or danger notification
			$this->setStatus("battery"); //and for status to null to remove the info

		}
	}

	public function preUpdate() {
		if ($this->isWidgetMap()) return;

		$save = false;

		if ($this->getConfiguration('scenariosEnabled') == '') {
			$this->setConfiguration('scenariosEnabled', '1');
			$save = true;
		}
		if ($this->getConfiguration('webviewEnabled') == '') {
			$this->setConfiguration('webviewEnabled', '1');
			$save = true;
		}
		if ($this->getConfiguration('automationsEnabled') == '') {
			$this->setConfiguration('automationsEnabled', '1');
			$save = true;
		}
		if ($this->getConfiguration('editEnabled') == '') {
			$this->setConfiguration('editEnabled', '1');
			$save = true;
		}

		if ($save) $this->save(true);
	}

	public function postUpdate() {
		if ($this->isWidgetMap()) return;

		$this->createCommands('all');
		if ($this->getConfiguration('platformOs') != '') {
			$this->createCommands($this->getConfiguration('platformOs'));
		}
		// multi-session: "Session" / "Session affichée", their list follows the sessions
		$this->updateSessionCmds();

		$confCmd = $this->getConfiguration('cmdInShortcut');
		$cmd_ids = ($confCmd != '') ? explode(",", $confCmd) : array();
		$this->setListener($cmd_ids);

		$confControls = $this->getConfiguration('activeControlIds');
		JCLog::debug('------ confControls ' . $confControls);
		$cmdControls_ids = ($confControls != '') ? JeedomConnectDeviceControl::getInfoCmdIdsFromControls($this, explode(",", $confControls))  : array();

		JCLog::debug('------ cmdControls_ids ' . json_encode($cmdControls_ids));
		$this->setListener($cmdControls_ids, 'sendActiveControl');
	}

	public function preRemove() {
		if ($this->isWidgetMap()) return;

		$apiKey = $this->getConfiguration('apiKey');
		self::removeAllData($apiKey);
	}

	public function isWidgetMap() {
		return ($this->getConfiguration('jceqtype') == "map");
	}


	public static function getAllJCequipment() {
		$allEq = array();
		/** @var JeedomConnect $eqLogic */
		foreach (eqLogic::byType('JeedomConnect') as $eqLogic) {
			if ($eqLogic->isWidgetMap()) continue;
			$allEq[] = $eqLogic;
		}
		return $allEq;
	}

	public static function preConfig_latitude($value) {
		return preg_replace('/(?!^)-|[^0-9.,-]/', '', trim($value));
	}
	public static function preConfig_longitude($value) {
		return preg_replace('/(?!^)-|[^0-9.,-]/', '', trim($value));
	}

	/**
	 * Port de l'API go2rtc (Go2rtc::getPort) : vide = 1984 ; refusé s'il est
	 * invalide ou s'il est celui du pont WebRTC (Go2rtc::getBridgePort, 1985
	 * par défaut, en écoute sur 127.0.0.1).
	 */
	public static function preConfig_go2rtcPort($value) {
		$value = trim((string) $value);
		if ($value === '') {
			return Go2rtc::DEFAULT_PORT;
		}
		if (!ctype_digit($value) || intval($value) < 1 || intval($value) > 65535) {
			throw new Exception(__('Port go2rtc invalide : ', __FILE__) . $value);
		}
		if (intval($value) == Go2rtc::getBridgePort()) {
			throw new Exception(sprintf(__('Le port %d est déjà utilisé par le pont WebRTC du plugin, choisissez-en un autre pour go2rtc', __FILE__), intval($value)));
		}
		return intval($value);
	}

	public static function postConfig_go2rtcPort($value) {
		Go2rtc::applyPortChange();
	}
	/**
	 * ensure userImgPath doesn't start with / and ends with /
	 */
	public static function preConfig_userImgPath($value) {

		$userImgPath = ltrim($value, "/");
		if (substr($userImgPath, -1) != "/") {
			$userImgPath .= "/";
		}

		$realPath = __DIR__ . '/../../../../' . $userImgPath;
		if (!is_dir($realPath)) {
			if (!mkdir($realPath)) JCLog::error("mkdir FAILED for => " . $realPath);
		}

		return $userImgPath;
	}

	public static function removeAllData($apiKey) {
		@unlink(self::$_qr_dir . $apiKey . '.png');
		@unlink(self::$_config_dir . $apiKey . ".json");
		@unlink(self::$_config_dir . $apiKey . ".json.generated");
		foreach (glob(self::$_config_dir . $apiKey . '-*.json*') ?: array() as $sessionFile) {
			@unlink($sessionFile);
		}
		@unlink(self::$_notif_dir . $apiKey . ".json");
		JeedomConnectUtils::delTree(self::$_backup_dir . $apiKey);

		$allKey = config::searchKey('customData::' . $apiKey, 'JeedomConnect');
		foreach ($allKey as $item) {
			config::remove($item['key'], 'JeedomConnect');
		}
		JeedomConnectComputer::clear($apiKey);
	}

	public function postRemove() {
	}

	public function createCommands(string $type) {
		$configFile = JeedomConnectUtils::getFileContent(self::$_plugin_config_dir . '/params.json');
		$dict = $configFile['dictionary'];
		// the same commands on Windows, Mac and Linux
		if (JeedomConnectComputer::isComputer($type)) $type = 'computer';
		try {
			if (isset($configFile['cmds'][$type])) {
				$this->createCommandsFromConfigFile($configFile['cmds'][$type], $dict);
			} else {
				JCLog::error($type . ' not found in config');
			}
		} catch (Exception $e) {
			JCLog::error('Cannot save Cmd for this EqLogic -- ' . $e->getMessage());
		}
	}

	public function createCommandsFromConfigFile($commands, $dict) {
		$cmd_updated_by = array();
		foreach ($commands as $cmdData) {
			$cmd = $this->getCmd(null, $cmdData["logicalId"]);

			if (!is_object($cmd)) {
				JCLog::debug('cmd creation  => ' . $cmdData["name"] . ' [' . $cmdData["logicalId"] . ']');

				$cmd = new cmd();
				$cmd->setLogicalId($cmdData["logicalId"]);
				$cmd->setEqLogic_id($this->getId());

				if (isset($cmdData["isVisible"])) {
					$cmd->setIsVisible($cmdData["isVisible"]);
				}

				if (isset($cmdData["isHistorized"])) {
					$cmd->setIsHistorized($cmdData["isHistorized"]);
				}

				if (isset($cmdData["generic_type"])) {
					$cmd->setGeneric_type($cmdData["generic_type"]);
				}

				if (isset($cmdData["unite"])) {
					$cmd->setUnite($cmdData["unite"]);
				}

				if (isset($cmdData["order"])) {
					$cmd->setOrder($cmdData["order"]);
				}
			}

			$cmd->setName(__($cmdData["name"], __FILE__));

			$cmd->setType($cmdData["type"]);
			$cmd->setSubType($cmdData["subtype"]);

			if (isset($cmdData['configuration'])) {
				foreach ($cmdData['configuration'] as $key => $value) {
					if ($key == 'listValueToCreate') {
						$key = 'listValue';
						$value = JeedomConnectUtils::createListOption(explode(";", $value), $dict);
					}
					$cmd->setConfiguration($key, $value);
				}
			}

			if (isset($cmdData['display'])) {
				foreach ($cmdData['display'] as $key => $value) {
					$cmd->setDisplay($key, $value);
				}
			}

			if (isset($cmdData['template'])) {
				foreach ($cmdData['template'] as $key => $value) {
					$cmd->setTemplate($key, $value);
				}
			}

			if (isset($cmdData['updateCmd'])) {
				$cmd_updated_by[$cmdData["logicalId"]] = $cmdData['updateCmd'];
			}

			$cmd->save();
		}

		foreach ($cmd_updated_by as $cmdAction_logicalId => $cmdInfo_logicalId) {
			$cmdAction = $this->getCmd(null, $cmdAction_logicalId);
			$cmdInfo = $this->getCmd(null, $cmdInfo_logicalId);

			if (is_object($cmdAction) && is_object($cmdInfo)) {
				$cmdAction->setValue($cmdInfo->getId());
				$cmdAction->save();
			}
		}
	}

	public static function checkAllEquimentsAndUpdateConfig($widgetId) {
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$eqLogic->checkEqAndUpdateConfig($widgetId);
		}
	}

	/**
	 * checkAllEquimentsAndUpdateConfig for several widgets changed at once
	 * (command replacement): one new configuration version per equipment /
	 * session showing any of them, not one per widget.
	 *
	 * @param array $widgetIds
	 */
	public static function checkAllEquimentsAndUpdateConfigs($widgetIds) {
		$ids = array_map('intval', $widgetIds);
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$eqLogic->forEachSession(function ($eq) use ($ids) {
				$conf = $eq->getGeneratedConfigFile();
				if (!$conf) return;
				foreach ($conf['payload']['widgets'] as $widget) {
					if (in_array(intval($widget['id']), $ids, true)) {
						$eq->generateNewConfigVersion('widgets');
						return;
					}
				}
			});
			$external = $eqLogic->getExternalWidgetIds();
			if (count(array_intersect($ids, $external)) > 0) {
				$eqLogic->saveExternalWidgets($external);
			}
		}
	}

	public function checkEqAndUpdateConfig($widgetId) {
		$this->forEachSession(function ($eqLogic) use ($widgetId) {
			$eqLogic->checkSessionAndUpdateConfig($widgetId);
		});
		$this->checkExternalAndUpdateConfig($widgetId);
	}

	public function checkSessionAndUpdateConfig($widgetId) {

		JCLog::debug('Checking if widget ' . $widgetId . ' exist on equipment "' . $this->getName() . '" [' . $this->getConfigKey() . ']');

		$conf = $this->getGeneratedConfigFile();
		$exist = false;

		if (!$conf) {
			JCLog::debug('No config content retrieved');
			return;
		}


		foreach ($conf['payload']['widgets'] as $widget) {
			if ($widget['id']  == $widgetId) {
				$exist = true;
				break;
			}
		}

		if ($exist) {
			$this->generateNewConfigVersion($widgetId);
		} else {
			JCLog::debug($widgetId . ' NOT found in the current equipment');
		}
	}

	public function generateNewConfigVersion($widgetId = 'widgets') {
		$confStd = $this->getConfig();
		if (is_null($confStd)) return false;
		$configVersion = $this->getNextConfigVersion($confStd['payload']['configVersion'] ?? 0);
		JCLog::debug($widgetId . ' found in the current equipment -- updating configVersion to ' . $configVersion . ' [' . $this->getConfigKey() . ']');

		//update configVersion in the file
		$confStd['payload']['configVersion'] =  $configVersion;
		$this->saveConfig($confStd);

		//update configVersion in the equipment configuration (saved)
		$this->setConfigVersion($configVersion);

		JCLog::debug('Renewing the version of the widgets configuration');
		$this->getConfig(true, true);
		return true;
	}

	public static function getWidgetParam($only_name = true, $widget_types = array()) {
		$widgetsConfigJonFile = json_decode(file_get_contents(self::$_plugin_config_dir . 'widgetsConfig.json'), true);
		$count_widget_types = count($widget_types);

		$result = array();
		foreach (array_merge($widgetsConfigJonFile['widgets'], $widgetsConfigJonFile['components']) as $config) {
			if ($count_widget_types > 0 && !in_array($config['type'], $widget_types)) continue;

			$result[$config['type']] = $only_name ? $config['name'] : $config;
		}
		return $result;
	}

	public function moveWidgetIndex($widgetId, $parentId, $currentIndex, $newIndex) {
		try {
			JCLog::debug('moveWidgetIndex data : ' . $widgetId . ' - ' . $parentId . ' - ' . $currentIndex . ' - ' . $newIndex);
			$conf = $this->getConfig();
			if ($conf) {
				foreach (array('widgets', 'groups') as $type) {
					JCLog::debug('moveWidgetIndex -- dealing with type : ' . $type);
					foreach ($conf['payload'][$type] as $key => $value) {
						// JCLog::debug( 'moveWidgetIndex -- checking widget  : ' . json_encode($conf['payload']['widgets'][$key]) ) ;
						// JCLog::debug( 'moveWidgetIndex -- parentId  : ' . $value['parentId'] ) ;
						// JCLog::debug( 'moveWidgetIndex -- index : ' . $value['index'] ) ;

						if ($value['parentId']  != $parentId) continue;
						if ($value['index']  == $currentIndex) {
							$conf['payload'][$type][$key]['index'] = $newIndex;
							continue;
						}

						if ($currentIndex < $newIndex) {
							if ($value['index']  < $currentIndex || $value['index'] > $newIndex) continue;

							$conf['payload'][$type][$key]['index'] = intval($conf['payload'][$type][$key]['index']) - 1;
						} else {
							if ($value['index']  > $currentIndex || $value['index'] < $newIndex) continue;

							$conf['payload'][$type][$key]['index'] = intval($conf['payload'][$type][$key]['index']) + 1;
						}
					}
				}

				$this->saveConfig($conf);
			}
			$this->generateNewConfigVersion();
			return true;
		} catch (Exception $e) {
			JCLog::error('Unable to move index : ' . $e->getMessage());
			return false;
		}
	}

	public function removeWidgetConf($idToRemoveList) {

		$remove = false;

		$conf = $this->getConfig();

		JCLog::debug('Removing widget in equipement config file -- ' . json_encode($conf));
		if ($conf) {
			foreach ($conf['payload']['widgets'] as $key => $value) {
				if (in_array($value['id'], $idToRemoveList)) {
					JCLog::debug('Removing that widget item config -- ' . json_encode($value));
					unset($conf['payload']['widgets'][$key]);
					$remove = true;
				}
			}

			// weather of the header clock: the widget may be in no menu
			if (in_array($conf['payload']['weather']['widgetId'] ?? null, $idToRemoveList)) {
				$conf['payload']['weather'] = new stdClass();
				$remove = true;
			}

			if ($remove) {
				$conf['payload']['widgets'] = array_values($conf['payload']['widgets']);
				JCLog::info('Widget ID ' . json_encode($idToRemoveList) . ' has been removed on equipement ' . $this->getName());
				$this->saveConfig($conf);
				$this->cleanCustomData();
				$this->generateNewConfigVersion();
				return;
			} else {
				JCLog::info('Widget ID ' . json_encode($idToRemoveList) . ' not found in equipement ' . $this->getName());
			}
		} else {
			JCLog::warning('No config content retrieved');
		}
		return;
	}

	public function resetConfigFile() {
		JCLog::debug('reseting configuration for equipment "' . $this->getName() . '" [' . $this->getConfiguration('apiKey') . ']');
		$this->forEachSession(function ($eqLogic) {
			$eqLogic->saveConfig(self::$_initialConfig);
			$eqLogic->cleanCustomData();
		});
	}

	public static function getPluginInfo() {
		// single channel since 1.31.0: no more "typeVersion" (beta / stable) nor beta enrollment link
		return json_decode(file_get_contents(self::$_plugin_info_dir . 'version.json'), true);
	}

	public static function displayMessageInfo() {

		$pluginInfo = self::getPluginInfo();

		$apkVersionRequired = $pluginInfo['require'];
		message::add('JeedomConnect',  'Ce plugin nécessite d\'utiliser l\'application en version minimum : ' . $apkVersionRequired . '. Si nécessaire, pensez à mettre à jour votre application depuis votre Store');
	}


	public function toHtml($_version = 'dashboard') {
		$type = $this->getConfiguration('jceqtype', 'none');
		if ($type != 'map') return parent::toHtml($_version);

		$replace = $this->preToHtml($_version);
		if (!is_array($replace)) {
			return $replace;
		}

		$version = jeedom::versionAlias($_version);

		return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'map', 'JeedomConnect')));
	}

	public static function createMapEquipment() {
		$eqMap = eqLogic::byLogicalId('jcmapwidget', 'JeedomConnect');
		if (is_object($eqMap)) return;

		$eqMap = new eqLogic();
		$eqMap->setName('Localisation');
		$eqMap->setLogicalId('jcmapwidget');
		$eqMap->setConfiguration('jceqtype', 'map');
		$eqMap->setIsEnable(1);
		$eqMap->setEqType_name(__CLASS__);
		$eqMap->save();
	}

	public function addInEqConfiguration($key, $value, $separator = ',') {

		if (is_array($value)) {
			$arr = array();
			foreach ($value as $val) {
				JCLog::debug('Adding ' . $val . ' in configuration ' . $key);
				$arr[] = $val;
			}
			$str = implode($separator, array_filter($arr));
		} else {
			$str = $value;
		}

		$this->setConfiguration($key, $str);
		$this->save();

		return null;
	}


	/**
	 * Max number of command ids stored in a single listener row.
	 * Core's `listener.event` column is a `varchar(511)` holding a JSON array of `"#id#"`
	 * entries (~10-12 chars each with quotes/comma) - a single listener can only hold ~40-50
	 * ids before MySQL strict mode rejects the save with "Data too long for column 'event'".
	 * Spreading ids across several listener rows keeps each row well under that limit.
	 */
	private const LISTENER_CHUNK_SIZE = 30;

	/**
	 * @return listener[]
	 */
	private function getListeners($fx = 'sendCmdInfoToShortcut') {
		$listeners = array_filter(listener::byClass(__CLASS__), function ($listener) use ($fx) {
			return $listener->getFunction() === $fx && $listener->getOption('id') == $this->getId();
		});
		usort($listeners, function ($a, $b) {
			return $a->getOption('chunk', 0) <=> $b->getOption('chunk', 0);
		});
		return array_values($listeners);
	}

	private function removeListener($fx) {
		foreach ($this->getListeners($fx) as $listener) {
			$listener->remove();
		}
	}

	private function setListener(array $cmd_ids = array(), string $fx = 'sendCmdInfoToShortcut') {
		JCLog::debug('------ setListener started -- adding listener for fx ' . $fx);
		JCLog::trace('------ setListener started -- ids ' . json_encode($cmd_ids));

		if ($this->getIsEnable() == 0 || count($cmd_ids) == 0) {
			JCLog::trace('remove listener');
			$this->removeListener($fx);
			return;
		}

		$existingListeners = $this->getListeners($fx);
		$chunks = array_chunk(array_values(array_filter($cmd_ids, 'is_numeric')), self::LISTENER_CHUNK_SIZE);

		foreach ($chunks as $index => $chunkIds) {
			/** @var listener $listener */
			$listener = $existingListeners[$index] ?? null;
			if (!is_object($listener)) {
				$listener = new listener();
				$listener->setClass(__CLASS__);
				$listener->setFunction($fx);
				$listener->setOption(array('id' => $this->getId(), 'chunk' => $index));
			}
			$listener->emptyEvent();

			foreach ($chunkIds as $cmd_id) {
				$cmd = cmd::byId($cmd_id);
				if (!is_object($cmd)) continue;
				JCLog::debug(' -- add listener for cmd ' . $cmd_id . ' (chunk ' . $index . ')');
				$listener->addEvent($cmd_id);
			}
			$listener->save();
		}

		// Drop leftover rows from a previous, larger chunk count (e.g. fewer active controls now).
		for ($i = count($chunks); $i < count($existingListeners); $i++) {
			$existingListeners[$i]->remove();
		}

		JCLog::debug('------ setListener end for fx ' . $fx);
	}

	public static function sendCmdInfoToShortcut($_option) {
		JCLog::debug('sendCmdInfoToShortcut started -->>> ' . json_encode($_option));

		$result = JeedomConnectUtils::addTypeInPayload(JeedomConnectUtils::getCmdInfoDataIds(array($_option['event_id']), false), 'SET_QSTILES_INFO');;

		/** @var JeedomConnect $eqLogic */
		$eqLogic = eqLogic::byId($_option['id']);
		$eqLogic->sendNotif($eqLogic->getLogicalId(), $result);
		JCLog::debug('---- sendCmdInfoToShortcut end -->>> ' . json_encode($result));
	}

	public static function sendActiveControl($_option) {
		JCLog::debug('sendActiveControl started -->>> ' . json_encode($_option));

		/** @var JeedomConnect $eqLogic */
		$eqLogic = eqLogic::byId($_option['id']);

		if (!is_object($eqLogic)) {
			JCLog::warning('sendActiveControl - No eqLogic with id  [' . $_option['id'] . ']');
			return;
		}

		// CHECK if control page has been displayed since the last 5 min (300sec)
		$lastTime = $eqLogic->getConfiguration('activeControlTime', 0);
		$diff = time() - $lastTime;
		// JCLog::debug('diff : ' . $diff);
		if ($diff > 300) {
			JCLog::debug('Not sending sendActiveControl result - time exceed');
			return;
		}

		$confControls = $eqLogic->getConfiguration('activeControlIds');

		$result = array();
		foreach (explode(",", $confControls) as $widgetId) {
			// JCLog::debug('checking control ID : ' . $widgetId);

			// get the widget conf from generated file of the current eqlogic
			$widget = $eqLogic->getGeneratedWidget($widgetId, false, '');
			// JCLog::debug('getting widget : ' . json_encode($widget));

			// if there is no result -> continue
			if (empty($widget)) continue;

			// retrieve the IDs used in this widget
			$cmdIds = JeedomConnectUtils::getInfosCmdIds($widget);
			// JCLog::debug('cmdIds : ' . json_encode($cmdIds));

			// if the event is coming from a cmdId that is used in the widget, 
			// then get the device info on that widget otherwise do nothing (next)
			if (in_array($_option['event_id'], $cmdIds)) {
				// JCLog::debug('  ----  cmd found in widget ! ');
				$cmdIds = array_unique(array_filter($cmdIds, 'strlen'));
				$cmdData = JeedomConnectUtils::getCmdValues($cmdIds);

				$deviceConfig = JeedomConnectDeviceControl::safeDeviceConfig($widget, $cmdData['data']);
				if ($deviceConfig != null) {
					$result[] =  $deviceConfig;
				}
			}
		}

		if (!empty($result)) {
			$payload = JeedomConnectUtils::addTypeInPayload(array("devices" => $result), 'SET_CONTROLS_INFO');
			$eqLogic->sendNotif($eqLogic->getLogicalId(), $payload);
		}
		JCLog::debug('---- sendActiveControl end -->>> ' . json_encode($payload));
	}

	public function getUser() {
		return user::byId($this->getConfiguration('userId'));
	}

	/**
	 * User signed in on the app, who may not be the one of the equipment (an administrator on the equipment of
	 * somebody else). Known since its last connection (CONNECT), else the user of the equipment.
	 */
	public function getAppUser() {
		$userId = $this->getConfiguration('connectedUserId');
		return $userId != '' ? user::byId($userId) : $this->getUser();
	}

	/** Same rule as the app (userProfil), checked again here: see apiHelper::$_adminMethods */
	public function isAppAdmin() {
		$user = $this->getAppUser();
		return is_object($user) && $user->getEnable() == 1 && $user->getProfils() == 'admin';
	}

	public function getUserProfile($isAdmin = false) {
		$user = $this->getUser();
		if (is_object($user)) {
			if ($isAdmin) {
				return $user->getProfils() == 'admin';
			}

			return $user->getProfils();
		}
		return '';
	}

	public static function getConfigForCommunity($str = true) {

		$infoPlugin = '<b>Version JC</b> : ' . config::byKey('version', 'JeedomConnect', '#NA#') . '<br/>';

		$infoPlugin .= '<b>Version OS</b> : ' .  system::getDistrib() . ' ' . system::getOsVersion() . '<br/>';

		$infoPlugin .= '<b>Version PHP</b> : ' . phpversion() . '<br/>';

		list($tag,) = self::getNotifBinVersion();
		$infoPlugin .= '<b>Bin</b> : ' . self::install_notif_info() . ' / ' . $tag . '<br/>';
		$dep = self::dependancy_info();
		$infoPlugin .= '<b>Dépendances</b> : ' . ($dep['state'] ?? 'N/A') . '<br/><br/>';

		$infoPlugin .= '<b>Equipements</b> : <br/>';

		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$platformOs = $eqLogic->getConfiguration('platformOs');
			$platform = $platformOs != '' ? 'sur ' . $platformOs : $platformOs;

			$versionAppConfig = $eqLogic->getConfiguration('appVersion');
			$versionAppTypeConfig = $eqLogic->getConfiguration('appTypeVersion');
			$buildVersion = $eqLogic->getConfiguration('buildVersion');
			// single channel since 1.31.0: only an app of the former beta channel is still flagged
			$oldBeta = ($versionAppTypeConfig == 'beta') ? ' (ancienne bêta)' : '';
			$buildVersionApp = ($buildVersion != '') ? ' (' . $buildVersion . ')' : '';
			$versionApp = $versionAppConfig != '' ? 'v' . $versionAppConfig . $buildVersionApp . $oldBeta : $versionAppConfig;

			$connexionType = $eqLogic->getConfiguration('useWs') == '1' ? 'ws'  : '';
			$withPolling = $eqLogic->getConfiguration('polling') == '1' ? 'polling'  : '';

			$osVersionConfig = $eqLogic->getConfiguration('osVersion');
			$osVersion = $osVersionConfig != '' ? ' [os : ' . $osVersionConfig . ']'  : '';

			$cpl =  (($connexionType . $withPolling) == '')  ? '' : ' (' . ((($connexionType != '' && $withPolling != '')) ? ($connexionType . '/' . $withPolling) : (($connexionType ?: '')  . ($withPolling ?: ''))) . ')';

			$infoPlugin .= '&nbsp;&nbsp;' .  $eqLogic->getName();
			if ($platform == '' && $versionApp == '') {
				$infoPlugin .= ' : non enregistré';
			} else {
				$infoPlugin .=  ' : ' . $versionApp . ' ' . $platform . $osVersion . $cpl;
			}

			$infoPlugin .= ' - ' . JeedomConnectUtils::getUserInfo($eqLogic->getConfiguration('userId'));
			$infoPlugin .=  '<br/>';
		}

		/*
		$nbWar = 0;
		$arrWar = array();
		$nbErr = 0;
		$arrErr = array();
		foreach ((jeedom::health()) as $datas) {
			if ($datas['state'] === 2) {
				$nbWar++;
				$arrWar[] = $datas['name'];
			} else if (!$datas['state']) {
				$nbErr++;
				$arrErr[] = $datas['name'];
			}
		}
		
		$info = 'Infos Santé : <br/>';
		if ($nbWar > 0) $info .= ' ' . $nbWar . ' warning (' . implode(', ', $arrWar) . ') <br/>';
		if ($nbErr > 0) $info .= ' ' . $nbErr . ' erreur (' . implode(', ', $arrErr) . ') <br/>';

		$infoPlugin .= $info;
		*/


		if ($str) {
			$infoPlugin = '<br/>```<br/>' . str_replace(array('<b>', '</b>', '&nbsp;'), array('', '', ' '), $infoPlugin) . '<br/>```<br/>';
		}

		return $infoPlugin;
	}

	public static function jobExecutor($options) {
		JeedomConnectAutomations::jobExecutor($options);
	}

	/*
	 ************************************************************************
	 ****************** FUNCTION TO UPDATE CONF FILE FORMAT *****************
	 ******************    AND CREATE WIDGET ACCORDINGLY    *****************
	 ************************************************************************
	 */

	public static function migrationAllNotif() {
		$result = array();
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			foreach ($eqLogic->getCmd() as $cmd) {
				// JCLog::debug( '    | checking cmd : ' . $cmd->getName());
				if ($cmd->getLogicalId() != 'notifall' && strpos(strtolower($cmd->getLogicalId()), 'notif') !== false) {
					if ($cmd->getConfiguration('notifAll', false)) {
						// JCLog::debug( '    ++ adding cmd : ' . $cmd->getId());
						$cmd->setConfiguration('notifAll', '');
						$cmd->save();
						$result[] = $cmd->getId();
					}
				}
			}
		}

		config::save('notifAll', json_encode(array("name" => "Notifier les appareils JC", "cmd" => $result)), 'JeedomConnect');
		config::save('migration::notifAll', 'done', 'JeedomConnect');
	}

	public static function migrationAllNotif2() {
		$cmdNotif = config::byKey('notifAll', 'JeedomConnect', array());

		if (!isset($cmdNotif['name'])) {
			config::save('notifAll', json_encode(array("name" => "Notifier les appareils JC", "cmd" => $cmdNotif)), 'JeedomConnect');
		}
		config::save('migration::notifAll2', 'done', 'JeedomConnect');
	}


	public static function migrateAppPref() {
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$apiKey = $eqLogic->getLogicalId();

			$bkpDir = self::$_backup_dir . $apiKey;
			if (!is_dir($bkpDir)) continue;

			$files = JeedomConnectUtils::getFiles(realpath($bkpDir), false, false);
			foreach ($files as $item) {
				$fileInfo = pathinfo($item['path']);
				rename($item['path'], $bkpDir . '/appPref-' . $fileInfo['basename']);
			}
		}

		config::save('migration::appPref', 'done', 'JeedomConnect');
	}

	public static function migrateCustomData() {
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$apiKey = $eqLogic->getConfiguration('apiKey');
			// JCLog::debug('checking ' . $eqLogic->getName . ' [' . $apiKey . ']', '_mig')

			$customDataOriginal = config::byKey('customData::' . $apiKey, 'JeedomConnect');

			// JCLog::debug('data  ' . json_encode($customDataOriginal), '_mig')

			/** @var ?array $customDataOriginal */
			if (array_key_exists('widgets', $customDataOriginal)) {
				// JCLog::debug('widgets exist ! ', '_mig')
				foreach ($customDataOriginal['widgets'] as $key => $value) {
					// JCLog::debug('key : ' . $key . ' -- value :' . json_encode($value), '_mig')
					config::save('customData::' . $apiKey . '::' . $key, json_encode($value), 'JeedomConnect');
				}
			}
			config::remove('customData::' . $apiKey, 'JeedomConnect');
		}

		config::save('migration::customData', 'done', 'JeedomConnect');
	}

	public static function migrateCondImg() {
		try {
			$hasChangesConf = false;
			//****** UPDATE ALL WIDGETS CONFIG  ******
			foreach (JeedomConnectWidget::getWidgets() as $widget) {
				$currentChange = false;
				$widgetId = $widget['id'];
				$widgetJC = $widget['widgetJC'];

				if (isset($widgetJC['statusImages']) && count($widgetJC['statusImages']) > 0) {

					foreach ($widgetJC['statusImages'] as $key => $value) {
						if (isset($value['operator']) && isset($value['info']) && isset($value['value'])) {
							$hasChangesConf = true; //to make the new generation action [last one]
							$currentChange = true;

							$operator = $value['operator'] == '=' ? '==' : $value['operator'];

							$cond = '#' . $value['info']['id'] . '# ' . $operator . ' ' . $value['value'];
							$value['condition'] = $cond;
							unset($value['info']);
							unset($value['operator']);
							unset($value['value']);
							$widgetJC['statusImages'][$key] = $value;
						}
					}

					if ($currentChange) JeedomConnectWidget::setConfiguration($widgetId, 'widgetJC', json_encode($widgetJC));
				}
			}


			//****** UPDATE ALL EQUIPMENT JSON CONFIG (summary)  ******
			/** @var JeedomConnect $eqLogic */
			foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
				$hasChangesEq = false;
				$jsonConfig = $eqLogic->getConfig();

				foreach ($jsonConfig['payload']['summaries']  as $main => $summary) {

					if (isset($summary['statusImages']) && count($summary['statusImages']) > 0) {

						foreach ($summary['statusImages'] as $key => $value) {
							$currentChange = false;
							if (isset($value['operator']) && isset($value['info']) && isset($value['value'])) {
								$hasChangesEq = true;  // for the global save action [one before the last]

								$operator = $value['operator'] == '=' ? '==' : $value['operator'];

								$cond = '#' . $value['info']['id'] . '# ' . $operator . ' ' . $value['value'];
								$value['condition'] = $cond;
								unset($value['info']);
								unset($value['operator']);
								unset($value['value']);
								$summary['statusImages'][$key] = $value;
								$currentChange = true;
							}
						}

						if ($currentChange) $jsonConfig['payload']['summaries'][$main] = $summary;
					}
				}

				if ($hasChangesEq || $hasChangesConf) {
					$eqLogic->saveConfig($jsonConfig);
					$eqLogic->generateNewConfigVersion();
				}
			}

			config::save('migration::imgCond', 'done', 'JeedomConnect');
		} catch (Exception $e) {
			JCLog::error('Unable to migrate Img Condition : ' . $e->getMessage());
		}
	}

	public function isConnected() {
		if ($this->getConfiguration('useWs', 0) == 0 && $this->getConfiguration('polling', 0) == 1) {
			return time() - $this->getConfiguration('lastSeen', 0) < 3;
		} else {
			return $this->getConfiguration('appState', 0) == 'active';
		}
	}
}

class JeedomConnectCmd extends cmd {

	public static $_widgetPossibility = array(
		'custom' => true
	);

	// notification options accepted as direct keys of the execCmd() options array
	// (ex: "gotoPageId" => 12), in addition to the "key=value|key=value" syntax in the title
	const NOTIF_OPTIONS = array('gotoPageId', 'gotoPageIdOnTap', 'gotoWidgetId', 'launchActivity');

	public function dontRemoveCmd() {
		return true;
	}

	public function cancelAsk($notificationId, $answer, $eqNameAnswered, $dateAnswer) {
		/** @var JeedomConnect $eqLogic */
		$eqLogic = $this->getEqLogic();

		$data = array(
			'type' => 'ASK_ALREADY_ANSWERED',
			'payload' => array(
				'notificationId' => $notificationId,
				'answer' => $answer,
				'fromEquipement' => $eqNameAnswered,
				'dateAnswer' => $dateAnswer
			)
		);

		// JCLog::debug( ' sending notif data ==> ' . json_encode($data));
		$eqLogic->sendNotif($this->getLogicalId(), $data, $this->getId());
	}

	public function execute($_options = array()) {
		if ($this->getType() != 'action') {
			return;
		}

		/** @var JeedomConnect $eqLogic */
		$eqLogic = $this->getEqLogic();

		// JCLog::debug( 'start for : ' . $this->getLogicalId());

		$logicalId = (strpos(strtolower($this->getLogicalId()), 'notifall') !== false) ? 'notifAll' : ((strpos(strtolower($this->getLogicalId()), 'notif') !== false) ? 'notif' : $this->getLogicalId());

		// JCLog::debug( 'will execute action : ' . $logicalId . ' -- with option ' . json_encode($_options));

		switch ($logicalId) {
			case 'notifAll':
				$cmdNotif = config::byKey($this->getLogicalId(), 'JeedomConnect', array());
				$orignalCmdId = $this->getId();
				$timestamp = round(microtime(true) * 10000);
				// JCLog::debug( ' all cmd notif all : ' . json_encode($cmdNotif));

				/** @var ?array $cmdNotif */
				foreach ($cmdNotif['cmd'] as $cmdId) {
					$cmd = cmd::byId($cmdId);
					$_options['orignalCmdId'] = $orignalCmdId;
					$_options['notificationId'] = $timestamp;

					$cmdNotifCopy = array_values(array_diff($cmdNotif['cmd'], array($cmdId)));
					$_options['otherAskCmdId'] = count($cmdNotifCopy) > 0 ? $cmdNotifCopy : null;
					$cmd->execute($_options);
				}
				break;

			case 'notif':

				// JCLog::debug( ' ----- running exec notif ! ---------');
				$myData = self::getTitleAndArgs($_options);

				if (key_exists('answer', $_options) && $myData['title'] == $_options['message']) $myData['title'] = null;

				$data = array(
					'type' => 'DISPLAY_NOTIF',
					'payload' => array(
						'cmdId' => $_options['orignalCmdId'] ?? $this->getId(),
						'title' => $myData['title'],
						'message' => $myData['args']['message'] ?? $_options['message'],
						'answer' => $_options['answer'] ?? null,
						'timeout' => $_options['timeout'] ?? null,
						'notificationId' => $_options['notificationId'] ?? round(microtime(true) * 10000),
						'otherAskCmdId' => $_options['otherAskCmdId'] ?? null,
						'options' => $myData['args'] ?? null
					)
				);
				if (isset($_options["files"]) || isset($myData["files"])) {
					$files = array();
					$optFiles = $_options["files"] ?? array();
					if (!is_array($optFiles)) $optFiles = explode(',', $optFiles);
					$arrayMerge = array_merge($optFiles, $myData["files"] ?? array());
					foreach ($arrayMerge as $file) {
						$file = trim($file);
						if ($file != '' && realpath($file)) array_push($files, realpath($file));
					}
					$data['payload']['files'] = $files;
				}
				// JCLog::debug(' notif payload ==> ' . json_encode($data), '_test')
				$eqLogic->sendNotif($this->getLogicalId(), $data, $this->getId());
				break;

			case 'goToPage':
				if ($_options['message'] == '') {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				$payload = array(
					'action' => 'goToPage',
					'pageId' => $_options['message']
				);
				if ($eqLogic->isConnected()) {
					JeedomConnectActions::addAction($payload, $eqLogic->getLogicalId());
				}
				break;

			case 'toaster':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				$payload = array(
					'action' => 'toaster',
					'message' => $_options['message']
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'launchApp':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				$payload = array(
					'action' => 'launchApp',
					'packageName' => $_options['message']
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'shellExec':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				$payload = array(
					'action' => 'shellExec',
					'cmd' => $_options['message']
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'screenOn':
				$payload = array(
					'action' => 'screenOn'
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'screenOff':
				$payload = array(
					'action' => 'screenOff'
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'getDeviceInfos':
				$payload = array(
					'action' => 'getDeviceInfos'
				);
				$eqLogic->sendAction($payload, $this, true);
				break;

			case 'eraseData':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				} elseif (strtolower($_options['message']) != 'erase') {
					JCLog::error('To use the erase data command, message field has to be filled with "erase"');
					return;
				}

				$payload = array(
					'action' => 'eraseData'
				);
				$eqLogic->sendAction($payload, $this, true);
				break;

			case 'play_sound':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				$payload = array(
					'action' => 'playSound',
					'sound' => $_options['message']
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'ringerMode':
				if (empty($_options['title'])) {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$payload = array(
					'action' => 'ringerMode',
					'mode' => $_options['title']
				);

				$eqLogic->sendAction($payload, $this);

				break;

			case 'dndMode':
				if (empty($_options['title'])) {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$payload = array(
					'action' => 'dndMode',
					'mode' => $_options['title']
				);

				$eqLogic->sendAction($payload, $this);

				break;

			case 'setVolume':
				if (empty($_options['title']) && $eqLogic->getConfiguration('platformOs') == 'android') {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				// 0 is a volume, not an empty field
				if (trim(strval($_options['message'] ?? '')) === '') {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$payload = array(
					'action' => 'setVolume',
					'volume' => intval($_options['message']),
					'type' => $_options['title'] ?? null
				);

				$eqLogic->sendAction($payload, $this);
				break;

			case 'tts':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				if (!empty($_options['title'])) {
					if (((string)(int)$_options['title'] !== $_options['title']) || (intval($_options['title']) < 0 || intval($_options['title']) > 100)) {
						JCLog::error('Field "' . $this->getDisplay('title_placeholder', 'Titre') . '" has to contain integer between 0 to 100 [cmdId : ' . $this->getId() . ']');
						return;
					}
				}
				$payload = array(
					'action' => 'tts',
					'message' => $_options['message'],
					'volume' => $_options['title']
				);
				$eqLogic->sendAction($payload, $this);
				break;

			case 'unlink':
				$eqLogic->removeDevice();
				break;


			case 'display_menu':
				if (empty($_options['title'])) {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$pageIds = explode(',', $_options['message']);
				$setVisible = $_options['title'] == 'show' ? true : false;

				$hasChange = false;

				$conf = $eqLogic->getConfig() ?? array();

				// check "menu haut"
				if (key_exists('payload', $conf) && key_exists('tabs', $conf['payload'])) {
					foreach ($conf['payload']['tabs'] as $key => $menu) {
						if (key_exists('id', $menu) && in_array($menu['id'], $pageIds)) {
							$menu['enable'] = $setVisible;
							$conf['payload']['tabs'][$key] = $menu;
							$hasChange = true;
						}
					}
				}

				// check "menu bas"
				if (key_exists('payload', $conf) && key_exists('sections', $conf['payload'])) {
					foreach ($conf['payload']['sections'] as $key => $menu) {
						if (key_exists('id', $menu) && in_array($menu['id'], $pageIds)) {
							$menu['enable'] = $setVisible;
							$conf['payload']['sections'][$key] = $menu;
							$hasChange = true;
						}
					}
				}

				if ($hasChange) {
					JCLog::debug("saving new conf => " . json_encode($conf));
					$eqLogic->saveConfig($conf);
					$eqLogic->generateNewConfigVersion('display_menu');
				} else {
					JCLog::debug("nothing to change...");
				}

				break;

			case 'display_widget':
				if (empty($_options['title'])) {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$widgetIds = explode(',', $_options['message']);
				$setVisible = $_options['title'] == 'show' ? true : false;

				$cond = "'enable' == #auto#";
				$hasChange = false;

				foreach ($widgetIds as $widgetId) {

					$customConf = $eqLogic->getCustomConf($widgetId);
					if (!$setVisible) {
						// JCLog::debug('Masquer // position =>' .  strpos(json_encode($customConf), $cond));
						if (strpos(json_encode($customConf), $cond) === false) {
							if ($customConf == "") $customConf = array();
							// if ($customConf == "") $customConf = array('widgetId' => $widgetId);

							$initialValue = (($customConf['visibilityCond'] ?? '') != '') ? ($customConf['visibilityCond'] . ' && ') : '';
							$customConf['visibilityCond'] = $initialValue . $cond;
							$hasChange = true;
						}
					} else {
						// JCLog::debug('Afficher // position =>' .  strpos(json_encode($customConf), $cond));
						if (strpos(json_encode($customConf), $cond) !== false) {
							$customConf['visibilityCond'] = trim(str_replace(array('&& ' . $cond, $cond), array('', ''), $customConf['visibilityCond']));

							if ($customConf['visibilityCond'] == '') unset($customConf['visibilityCond']);

							$hasChange = true;
						}
					}

					if (count($customConf) == 0) {
						$eqLogic->removeCustomConf($widgetId);
					} else {
						$eqLogic->saveCustomConf($widgetId, $customConf);
					}
				}

				if ($hasChange) {
					JCLog::trace(' ===>> has change !');
					$eqLogic->generateNewConfigVersion();
				} else {
					JCLog::trace("nothing to change...");
				}

				break;

			case 'update_pref_app':
				if (empty($_options['title'])) {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				if ($_options['title'] == 'none') {
					JCLog::error('Please select an action for cmd "' . $this->getName() . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				if (empty($_options['message']) && $_options['message'] != '0') {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				switch (strtoupper($_options['message'])) {
					case 'START':
					case 'RUN':
					case 'MARCHE':
					case 'ON':
					case '1':
						$finalValue = 'ON';
						break;

					case 'STOP':
					case 'ARRET':
					case 'OFF':
					case '0':
						$finalValue = 'OFF';
						break;

					default:
						$finalValue = $_options['message'];
						break;
				}

				$payload = array(
					'action' => $_options['title'],
					'arg' => $finalValue
				);

				// JCLog::debug( 'payload sent ' . json_encode($payload));
				$eqLogic->sendAction($payload, $this);
				break;

			case 'remove_custo':
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$exist = $eqLogic->getCustomConf($_options['message']);
				JCLog::debug('custom exist => ' . json_encode($exist));
				$result = $eqLogic->removeCustomConf($_options['message']);
				if ($result) $eqLogic->generateNewConfigVersion();

				break;
			case 'send_sms':
				if (empty($_options['title'])) {
					JCLog::error('Empty field "' . $this->getDisplay('title_placeholder', 'Titre') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}
				if (empty($_options['message'])) {
					JCLog::error('Empty field "' . $this->getDisplay('message_placeholder', 'Message') . '" [cmdId : ' . $this->getId() . ']');
					return;
				}

				$args = self::arg2arrayCustom($_options['title']);
				if (empty($args)) {
					$num = $_options['title'];
					$sim = null;
					$files = null;
				} elseif (!empty($args['numero'])) {
					$num = $args['numero'];
					$sim = $args['sim'] ?? null;
					$files = isset($args['files']) ? explode(',', $args['files']) :  null;
				} else {
					JCLog::error('No numero found');
					return;
				}

				if (!is_null($files)) {
					$filesTemp = array();
					foreach ($files as $file) {
						if (realpath($file)) {
							array_push($filesTemp, realpath($file));
						}
					}
					$files = !empty($filesTemp) ? $filesTemp :  null;
				}

				$payload = array(
					'action' => 'send_sms',
					'numero' => $num,
					'message' => $_options['message'],
					'simId' => $sim,
					'files' => $files
				);

				// JCLog::debug('payload sent ' . json_encode($payload), '_test')
				$eqLogic->sendAction($payload, $this);
				break;

			case JeedomConnect::SESSION_CMD:
				// multi-session: the app shows that session (at once while it is open, else when it comes back)
				$sid = $eqLogic->findSessionId($_options['select'] ?? '');
				if ($sid === null) {
					JCLog::error('Session inconnue : "' . ($_options['select'] ?? '') . '" [' . $eqLogic->getName() . ']');
					return;
				}
				$eqLogic->setActiveSession($sid);
				break;

			default:
				JCLog::error('unknow action [' . $logicalId . '] - options :' . json_encode($_options));
				break;
		}
	}


	public static function getTitleAndArgs($_options) {

		$optionsSupp = array();
		$args = array();
		$files = array();
		if (isset($_options['title'])) {
			$optionsSupp = self::arg2arrayCustom($_options['title']);
			//if no use of '|', then will try to use the standard fx
			// if (count($optionsSupp) == 0) $optionsSupp = arg2array($_options['title']);
		}

		if (empty($optionsSupp)) {
			$titre = $_options['title'] ?? '';
		} else {
			foreach ($optionsSupp as $key => $value) {
				$optionsSupp[$key] =  trim($value, '"');
			}

			$titre = isset($optionsSupp['title']) ? $optionsSupp['title'] : '';
			$args = $optionsSupp;
			if (isset($optionsSupp['title'])) unset($args['title']);

			if (isset($optionsSupp['files'])) {
				$files = explode(',', $optionsSupp['files']);
				unset($args['files']);
			}
		}

		foreach (self::NOTIF_OPTIONS as $key) {
			if (isset($_options[$key]) && is_scalar($_options[$key]) && trim($_options[$key]) !== '') {
				$args[$key] = trim($_options[$key]);
			}
		}
		return array('title' => $titre, 'args' => $args, 'files' => $files);
	}

	public static function arg2arrayCustom($data) {
		$dataArray = explode('|', $data);
		$result = array();
		foreach ($dataArray as $item) {
			$arg = explode('=', trim($item), 2);
			if (count($arg) == 2) {
				$result[trim($arg[0])] = trim($arg[1]);
			}
		}
		return $result;
	}

	public function getWidgetTemplateCode($_version = 'dashboard', $_clean = true, $_widgetName = '') {

		// if ($_version != 'scenario') return parent::getWidgetTemplateCode($_version, $_clean, $_widgetName);

		if ($this->getDisplay('title_with_list', '') != 1) return parent::getWidgetTemplateCode($_version, $_clean, $_widgetName);

		// $template = getTemplate('core', 'scenario', 'cmd.action.message_with_choice', 'JeedomConnect');
		$template = getTemplate('core', $_version, 'cmd.action.message_with_choice', 'JeedomConnect');

		if (!empty($template)) {
			if (version_compare(jeedom::version(), '4.2.0', '>=')) {
				if (!is_array($template)) return array('template' => $template, 'isCoreWidget' => false);
			} else {
				$replace = array();
				$replace['#listValue#'] = $this->getListOption();
				$html = template_replace($replace, $template);

				return $html;
			}
		}
		return parent::getWidgetTemplateCode($_version, $_clean, $_widgetName);
	}

	public function getListOption() {
		$listOption = '';
		if ($this->getConfiguration('listValue', '') != '') {
			$elements = explode(';', $this->getConfiguration('listValue', ''));
			$foundSelect = false;
			foreach ($elements as $element) {
				$coupleArray = explode('|', $element);
				$cmdValue = $this->getCmdValue();
				if (is_object($cmdValue) && $cmdValue->getType() == 'info') {
					if ($cmdValue->execCmd() == $coupleArray[0]) {
						$listOption .= '<option value="' . $coupleArray[0] . '" selected>' . $coupleArray[1] . '</option>';
						$foundSelect = true;
					} else {
						$listOption .= '<option value="' . $coupleArray[0] . '">' . $coupleArray[1] . '</option>';
					}
				} else {
					$listOption .= '<option value="' . $coupleArray[0] . '">' . $coupleArray[1] . '</option>';
				}
			}
			if (!$foundSelect) {
				$listOption = '<option value="none" selected>-- A SELECTIONNER --</option>' . $listOption;
			}
		}

		return $listOption;
	}
}
