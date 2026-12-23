<?php

/* * ***************************Includes********************************* */
// require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

require_once __DIR__  . '/JeedomConnectLock.class.php';
require_once __DIR__  . '/JeedomConnectLogs.class.php';

class JeedomConnectWidget extends config {

	public static $_plugin_id = 'JeedomConnect';

	public static function getMaxIndex() {
		return config::byKey('index::max', self::$_plugin_id) ?: '0';
	}

	public static function incrementIndex() {
		JCLog::debug('increment widget index ');
		$lock = new JeedomConnectLock('Widget_incrementIndex');
		try {
			if ($lock->Lock()) {
				$current = config::byKey('index::max', self::$_plugin_id) ?: '0';
				JCLog::debug('current index : ' . $current);

				$next = intval($current) + 1;
				config::save('index::max', strval($next), self::$_plugin_id);
				JCLog::debug('incrementIndex done');
				return $next;
			}
		} finally {
			unset($lock);
		}
	}

	public static function setConfiguration($_widgetId, $_key, $_value) {

		$currentConf = self::getConfiguration($_widgetId);
		JCLog::debug(' ## current conf ' . json_encode($currentConf));
		$conf = utils::setJsonAttr($currentConf, $_key, $_value);
		JCLog::debug(' ## conf saved ' . json_encode($conf));
		return self::saveConfig($conf, $_widgetId);
	}

	public static function getConfiguration($_widgetId, $_key = '', $_default = '') {

		$conf = self::byKey('widget::' . $_widgetId, self::$_plugin_id);
		// JCLog::info( ' ##  getConfiguration -- id '. $_widgetId. ' = retrieved : ' . json_encode($conf) ) ;
		return utils::getJsonAttr($conf, $_key, $_default);
	}

	/**
	 * Résout une URL de widget caméra (flux ou snapshot) : soit une valeur
	 * texte statique ($_urlKey), soit dynamique via une commande Jeedom
	 * ($_urlInfoKey, ex "streamUrlInfo"/"snapshotUrlInfo" -> execCmd()).
	 * Logique partagée par snapshot.php et Go2rtc::registerStream().
	 */
	public static function resolveConfUrl($conf, $_urlKey, $_urlInfoKey) {
		$url = $conf[$_urlKey] ?? '';

		if (isset($conf[$_urlInfoKey])) {
			$cmdId = $conf[$_urlInfoKey]['id'];
			$cmd = cmd::byId($cmdId);
			if (is_object($cmd)) {
				$url = $cmd->execCmd();
			}
		}
		return $url;
	}

	public static function getJsonData($_data, $_key = '', $_default = '') {

		// JCLog::info( ' ##  getJsonData  -- data received => ' . json_encode($_data) );
		$conf = json_encode($_data);
		return utils::getJsonAttr($conf, $_key, $_default);
	}

	public static function getAllConfigurations() {

		$result = array();
		foreach (config::searchKey('widget::', self::$_plugin_id)  as $config) {
			$id = str_replace('widget::', '', $config['key']);
			$newConf['id'] = $id;
			$newConf['key'] = $config['key'];
			$newConf['conf'] = $config['value'];

			if ($id != '' && is_numeric($id)) {
				array_push($result, $newConf);
			} else {
				JCLog::warning("something goes wrong with widget : " . json_encode($config));
			}
		}
		return $result;
	}

	public static function getWidgets($_id = 'all', $_fullConfig = true, $_onlyConfig = false, $check_type = true) {

		if ($_id === 'all') {
			if ($_fullConfig) JCLog::debug('getWidgets for all widgets with full config');
			$widgets = JeedomConnectWidget::getAllConfigurations();
		} else {
			$widgets = array();
			$tmp = JeedomConnectWidget::getConfiguration($_id, '', null);
			if (!empty($tmp)) {
				//JCLog::debug( ' tmp result for '.$_id. '>' . json_encode($tmp) . '<' );
				$tmp['conf'] = $tmp;
				array_push($widgets, $tmp);
			}
		}


		$allImgPath = self::getElementImgPath();
		// JCLog::debug('all img =>' . json_encode($allImgPath));

		$widgetArray = array();
		if (!empty($widgets)) {
			foreach ($widgets as $widget) {
				// JCLog::debug('** current widget =>' . json_encode($widget));
				$widgetItem = array();

				if ($check_type && !key_exists('type', $widget['conf'])) {
					JCLog::warning(' -- SKIP -- no type for widget : ' . json_encode($widget));
					continue;
				}

				if ($_onlyConfig) {
					$widgetItem = $widget['conf'] ?? '';
				} else {
					$widgetJC = $widget['conf'] ?? '';
					if ($_fullConfig) $widgetItem['widgetJC'] = $widgetJC;
					$widgetItem['enable'] = $widgetJC['enable'];
					$widgetItem['name'] = $widgetJC['name'] ?? 'inconnu';
					$widgetItem['nameDisplayed'] = $widgetJC['nameDisplayed'] ?? null;
					$widgetItem['type'] = $widgetJC['type'] ?? 'none';
					$widgetItem['roomId'] = $widgetJC['room'] ?? '';
					$widgetRoomObjet = jeeObject::byId($widgetItem['roomId']);
					$widgetItem['roomName'] = $widgetItem['roomId'] == 'global' ? 'Global' : (is_object($widgetRoomObjet) ? $widgetRoomObjet->getName() : 'Aucun');
					$widgetItem['id'] = $widgetJC['id'] ?? 'none';
					$widgetItem['component'] = $widgetJC['component'] ?? 'none';

					$typeImg = ($widgetItem['type'] == 'component') ? 'component-' . $widgetItem['component'] : $widgetItem['type'];
					$widgetItem['img'] = $allImgPath[$typeImg] ?? plugin::byId(self::$_plugin_id)->getPathImgIcon();
				}

				array_push($widgetArray, $widgetItem);
			}

			if (!$_onlyConfig) {
				$widgetArray = JeedomConnectUtils::orderWidget($widgetArray, 'object');
			}

			//JCLog::debug( ' final result sent >' . json_encode($widgetArray) );
		}
		return $widgetArray;
	}


	public static function getElementImgPath() {

		$widgetsConfigJonFile = json_decode(file_get_contents(JeedomConnect::$_plugin_config_dir . 'widgetsConfig.json'), true);

		$imgPath = array();
		$pluginImg = plugin::byId(self::$_plugin_id)->getPathImgIcon();

		foreach ($widgetsConfigJonFile['components'] as $config) {
			if (file_exists(__DIR__ . '/../../desktop/img/types/component-' . $config['type'] . '.svg')) {
				$imgPath['component-' . $config['type']] = 'plugins/JeedomConnect/desktop/img/types/component-' . $config['type'] . '.svg';
			} elseif (file_exists(__DIR__ . '/../../data/img/' . $config['img'])) {
				$imgPath['component-' . $config['type']] = 'plugins/JeedomConnect/data/img/' . $config['img'];
			} else {
				$imgPath['component-' . $config['type']] = $pluginImg;
			}
		}
		foreach ($widgetsConfigJonFile['widgets'] as $config) {
			if (file_exists(__DIR__ . '/../../desktop/img/types/' . $config['type'] . '.svg')) {
				$imgPath[$config['type']] = 'plugins/JeedomConnect/desktop/img/types/' . $config['type'] . '.svg';
			} elseif (file_exists(__DIR__ . '/../../data/img/' . $config['img'])) {
				$imgPath[$config['type']] = 'plugins/JeedomConnect/data/img/' . $config['img'];
			} else {
				$imgPath[$config['type']] = $pluginImg;
			}
		}
		return $imgPath;
	}

	public static function getWidgetsList() {

		$widgetArray = self::getWidgets('all', false);
		usort($widgetArray, function ($a, $b) {
			return strcmp($a['name'], $b['name']);
		});

		return $widgetArray;
	}

	public static function updateImgPath($widgetId, $newPath, $reload = true) {
		$widgetSettings = self::getConfiguration($widgetId);
		if (empty($widgetSettings)) {
			JCLog::debug('updateImgPath - widgetId ' . $widgetId . ' NOT found');
			return;
		}

		$widgetSettings['imgPath'] = $newPath;
		self::saveConfig($widgetSettings, $widgetId);
		JCLog::debug('updateImgPath - img path updated to "' . $newPath . '" for widget id [' . $widgetId . ']');
		if ($reload) JeedomConnect::checkAllEquimentsAndUpdateConfig($widgetId);
		return;
	}

	public static function updateConfig($widgetId, $key, $value = null, $reload = true) {

		$widgetJC = self::getConfiguration($widgetId);
		if (empty($widgetJC)) {
			JCLog::debug('updateConfig - widgetId ' . $widgetId . ' NOT found');
			return;
		}

		if (isset($widgetJC[$key])) {
			if (is_null($value)) {
				unset($widgetJC[$key]);
			} else {
				$widgetJC[$key] = $value;
			}
			// $widgetSettings['widgetJC'] = json_encode($widgetJC);

			JCLog::debug('updateConfig - key "' . $key . '" found - updating details id [' . $widgetId . '] - conf : ' . $value);
			self::saveConfig($widgetJC, $widgetId);
			if ($reload) JeedomConnect::checkAllEquimentsAndUpdateConfig($widgetId);
			return;
		}
		JCLog::debug('updateConfig - key ' . $key . ' NOT found');
	}

	public static function updateWidgetConfig($config, $reload = true) {
		if ($config != null) {
			$widgetId = $config['id'];

			JCLog::debug('   ---  updating widget id ' . $widgetId . ' with conf => ' . json_encode($config));
			self::saveConfig($config, $widgetId);
			if ($reload) JeedomConnect::checkAllEquimentsAndUpdateConfig($widgetId);
		}
	}

	// Champs dont la modification justifie de rappeler l'API go2rtc (voir
	// saveConfig()) - tout le reste (nom, sous-titre, ratio, refreshInterval
	// du snapshot...) n'a aucun effet sur l'enregistrement du flux WebRTC.
	private static $_go2rtcRelevantKeys = array('webrtcEnabled', 'streamUrl', 'streamUrlInfo', 'username', 'password', 'go2rtcTalkUrl', 'twoWayAudio', 'twoWayStreamUrl');

	private static function go2rtcRegistrationNeeded($previousConf, $conf) {
		if ($previousConf === null) {
			// nouvelle création : seulement pertinent si déjà coché à la création
			return !empty($conf['webrtcEnabled']);
		}
		foreach (self::$_go2rtcRelevantKeys as $key) {
			if (($previousConf[$key] ?? null) != ($conf[$key] ?? null)) {
				return true;
			}
		}
		return false;
	}

	// Un widget webview a besoin d'un tunnel hors-LAN exactement dans les
	// mêmes conditions que useProxy côté app (useUri() dans
	// components.js) : une localUrl renseignée, aucune url publique, et
	// aucune commande urlCmd (valeur dynamique explicitement gérée par
	// l'admin, jamais tunnelée).
	private static function webviewNeedsTunnel($conf) {
		return !empty($conf['localUrl']) && empty($conf['url']) && empty($conf['urlCmd']);
	}

	private static function cloudflareTunnelRegistrationNeeded($previousConf, $conf) {
		$neededBefore = $previousConf !== null && self::webviewNeedsTunnel($previousConf);
		$neededNow = self::webviewNeedsTunnel($conf);
		if ($neededNow && !$neededBefore) {
			return 'register';
		}
		if ($neededNow && ($previousConf['localUrl'] ?? null) != ($conf['localUrl'] ?? null)) {
			// Cible LAN modifiée alors que le tunnel était déjà actif - la
			// route existante doit pointer vers la nouvelle cible.
			return 'register';
		}
		if ($neededNow && empty($previousConf['cloudflareTunnelHostname'] ?? null)) {
			// Rattrape un premier enregistrement resté en échec (ex: quota
			// atteint à la création du widget) : sans ce cas, une simple
			// resauvegarde sans toucher à localUrl ne retentait jamais
			// registerRoute(), même après avoir levé le quota. On vérifie
			// previousConf (la conf STOCKÉE), pas $conf (la soumission du
			// client) : ce champ n'a pas d'input dédié et ne revient donc
			// jamais dans $conf - voir saveConfig() plus bas.
			return 'register';
		}
		if (!$neededNow && $neededBefore) {
			return 'unregister';
		}
		return null;
	}

	public static function saveConfig($conf, $widgetId = null) {

		$cpl = '';
		$isNew = is_null($widgetId);
		$previousConf = $isNew ? null : self::getConfiguration($widgetId, '', null);
		if ($isNew) {
			$widgetId = self::incrementIndex();
			$cpl = ' [new creation]';
		}

		if (($conf['type'] ?? '') == 'webview' && self::webviewNeedsTunnel($conf)
			&& empty($conf['cloudflareTunnelHostname'] ?? null) && !empty($previousConf['cloudflareTunnelHostname'] ?? null)) {
			// Le formulaire d'édition ne soumet jamais ce champ (aucun input
			// dédié - posé plus bas par CloudflareTunnel::registerRoute(),
			// jamais par l'utilisateur) : sans ce report depuis la conf
			// stockée, TOUTE sauvegarde normale du widget (même un simple
			// renommage) effaçait silencieusement le hostname de Jeedom, alors
			// que le tunnel reste parfaitement actif côté service VPS -
			// Jeedom "oubliait" juste où le trouver, cassant l'accès hors LAN
			// jusqu'à une resauvegarde qui change réellement localUrl (seul
			// déclencheur de cloudflareTunnelRegistrationNeeded() qui le
			// régénère).
			$conf['cloudflareTunnelHostname'] = $previousConf['cloudflareTunnelHostname'];
		}

		if (($conf['type'] ?? '') == 'frigate' && !empty($conf['frigateUrl']) && !empty($conf['frigateCameraName'])) {
			// Dérivation systématique (pas de report conditionnel façon
			// cloudflareTunnelHostname) : streamUrl est recalculé à chaque
			// sauvegarde à partir de frigateUrl+frigateCameraName (soumis par
			// le formulaire) et de la config de Frigate lue à ce moment-là (nom
			// du flux go2rtc, voir plus bas) - toujours cohérent avec l'état
			// courant, sans risque de valeur orpheline. Un renommage des flux
			// go2rtc côté Frigate nécessite donc de réenregistrer le widget.
			// Restream go2rtc intégré à Frigate, voir
			// https://docs.frigate.video/configuration/restream/ - doit être
			// activé côté Frigate (Settings > System > go2rtc streams), pas
			// automatique. Pas de #username#/#password# dans cette URL : le
			// restream RTSP de Frigate n'est pas couvert par son
			// authentification JWT (API HTTP uniquement) - username/password
			// du widget servent uniquement à l'API HTTP Frigate (historique).
			//
			// webrtcEnabled n'est PAS forcé ici (contrairement à une version
			// précédente) : c'est un champ du formulaire ("Flux vidéo
			// optimisé (go2rtc)", même option que le widget caméra générique)
			// que l'utilisateur pilote lui-même - le forcer retirait le choix
			// de repasser en RTSP direct (dépannage, latence LAN plus faible
			// quand l'accès hors LAN n'est pas nécessaire...). Seul streamUrl
			// est calculé automatiquement.
			$frigateHost = parse_url($conf['frigateUrl'], PHP_URL_HOST);
			$directSource = $conf['twoWayStreamUrl'] ?? '';
			$isWebrtcTalkSource = strpos($directSource, 'webrtc:') === 0;
			unset($conf['go2rtcTalkUrl']);
			if (!empty($directSource) && !$isWebrtcTalkSource) {
				// URL directe de la caméra renseignée : source du flux, À LA
				// PLACE du restream Frigate, que l'audio bidirectionnel soit
				// coché ou non. Avant, elle n'était utilisée qu'avec l'audio
				// bidirectionnel, et ignorée sinon alors même qu'elle était
				// remplie : le flux venait du restream de Frigate, dont la piste
				// audio est souvent absente ou en AAC (format des
				// enregistrements Frigate), que WebRTC ne sait pas lire -
				// constaté chez un utilisateur (Dahua VTO) : vidéo OK, aucune
				// piste audio reçue, alors que la même caméra avait le son
				// avec la case cochée. L'URL directe donne l'audio d'origine de
				// la caméra (souvent G.711, lisible en WebRTC).
				//
				// Audio bidirectionnel : URL sans fragment #... - dès qu'il y en
				// a un, go2rtc remplace sa valeur par défaut du backchannel
				// (activé), un simple #media=audio le désactivait. Variante
				// webrtc: (go2rtc de Frigate) : voir la branche suivante.
				//
				// Clichés, historique et clips passent toujours par l'API
				// Frigate (frigateCameraName) : seule la vidéo en direct change
				// de source.
				$conf['streamUrl'] = $conf['twoWayStreamUrl'];
				unset($conf['frigateRestreamName']);
			} elseif (!empty($frigateHost)) {
				// Nom du flux go2rtc de Frigate, qui peut différer du nom de la
				// caméra (voir FrigateClient::resolveRestreamName) - lu dans la
				// config de Frigate à chaque sauvegarde. Frigate injoignable ou
				// rien de concluant : repli sur le nom de la caméra
				// (comportement historique). Conservé dans la conf
				// (frigateRestreamName) pour le diagnostic.
				$restreamName = $conf['frigateCameraName'];
				try {
					require_once __DIR__ . '/FrigateClient.class.php';
					$resolved = FrigateClient::resolveRestreamName($widgetId, $conf);
					if (!empty($resolved)) {
						$restreamName = $resolved;
					} else {
						// Frigate joignable, mais aucun flux go2rtc pour cette
						// caméra (pas de section go2rtc, flux nommés sans lien
						// détectable avec la caméra...) : le restream répondra
						// 404 et le flux vidéo ne pourra pas démarrer (l'app
						// se replie alors sur le dernier cliché) - message
						// explicite plutôt qu'un échec silencieux.
						JCLog::warning('Frigate : aucun flux go2rtc trouvé pour la caméra ' . $conf['frigateCameraName'] . ' dans la configuration de Frigate (section go2rtc: streams) - le flux vidéo ne pourra pas démarrer, seuls les clichés seront affichés');
					}
				} catch (Exception $e) {
					JCLog::warning('Frigate : flux go2rtc de la caméra ' . $conf['frigateCameraName'] . ' non déterminé (' . $e->getMessage() . ') - nom de caméra utilisé');
				}
				if ($restreamName !== $conf['frigateCameraName']) {
					JCLog::info('Frigate : caméra ' . $conf['frigateCameraName'] . ' -> flux go2rtc ' . $restreamName);
				}
				$conf['frigateRestreamName'] = $restreamName;
				$conf['streamUrl'] = 'rtsp://' . $frigateHost . ':8554/' . rawurlencode($restreamName);
				if ($isWebrtcTalkSource) {
					// Source directe webrtc:ws://<frigate>:1984/api/ws?src=<flux> :
					// c'est le go2rtc de FRIGATE qui tient le canal retour de la
					// caméra (Home Assistant, annonces TTS... branchés dessus).
					// Une caméra n'a souvent qu'UN canal de conversation (Dahua
					// VTO) : notre go2rtc ne doit pas le demander lui-même (404 au
					// DESCRIBE pour le second demandeur), il passe par Frigate.
					// - Vidéo/son : restream RTSP ci-dessus, SANS backchannel.
					// - Canal retour : 2e source go2rtc (Go2rtc::registerStream),
					//   que go2rtc n'ouvre que lorsqu'un client envoie
					//   réellement du son - l'app ne négocie sa piste micro
					//   qu'à l'appui sur le bouton micro (webrtcPlayer.js).
					//   Source unique webrtc: = canal retour tenu chez Frigate
					//   pendant TOUT le visionnage : go2rtcClient (go2rtc
					//   internal/webrtc/client.go) offre toujours une piste
					//   sendonly, et les annonces de Home Assistant échouaient
					//   dès que la sonnette était ouverte dans l'app.
					// - Pas le restream ?backchannel=1 pour le canal retour : il
					//   n'annonce que le PREMIER codec du canal retour de la
					//   caméra (AAC sur un VTO Dahua), qu'un téléphone ne sait pas
					//   envoyer - en WebRTC, go2rtc Frigate négocie PCMU/PCMA.
					// Vérifié sur le terrain (Dahua VTO, Frigate go2rtc 1.9.14).
					$conf['go2rtcTalkUrl'] = $directSource;
				} elseif (!empty($conf['twoWayAudio'])) {
					// Audio bidirectionnel sans source directe : go2rtc Frigate
					// >= 1.9.9 (PR AlexxIT/go2rtc#1432), qui n'expose le
					// backchannel que sur demande explicite - et seulement si le
					// premier codec du canal retour de la caméra est envoyable
					// depuis un téléphone (G.711, Opus), sinon passer par une
					// source webrtc: (ci-dessus). streamUrl faisant partie de
					// $_go2rtcRelevantKeys, basculer l'option ré-enregistre le
					// flux auprès de go2rtc.
					$conf['streamUrl'] .= '?backchannel=1';
				}
			}
		}

		if (($conf['type'] ?? '') == 'camera') {
			unset($conf['go2rtcTalkUrl']);
			$talkSource = trim($conf['twoWayStreamUrl'] ?? '');
			if (!empty($conf['twoWayAudio']) && $talkSource !== '') {
				$conf['go2rtcTalkUrl'] = $talkSource;
			}
		}

		JCLog::debug('saveConfiguration details received for id : ' . $widgetId . $cpl . ' - conf : ' . json_encode($conf));
		try {
			config::save('widget::' . $widgetId, $conf, self::$_plugin_id);
		} catch (Exception $e) {
			JCLog::error("Error while saving widget => " . $e->getMessage());
			return null;
		}
		JCLog::debug('saveConfiguration done');

		if (in_array($conf['type'] ?? '', array('camera', 'frigate')) && self::go2rtcRegistrationNeeded($previousConf, $conf)) {
			// POC go2rtc : saveConfig() est le seul chokepoint commun à tous les
			// chemins de sauvegarde d'un widget (SET_WIDGET, création via
			// addGlobalWidgets, updateConfig...) - contrairement à
			// updateWidgetConfig(), qui n'est pas systématiquement appelée (ex:
			// création d'un nouveau widget caméra). Filtré aux changements
			// réellement pertinents pour éviter un appel réseau à go2rtc (et un
			// éventuel démarrage du démon) à chaque sauvegarde d'un widget
			// caméra, même pour un simple renommage.
			try {
				Go2rtc::registerStream($widgetId, $conf);
			} catch (Exception $e) {
				JCLog::error('go2rtc registerStream error : ' . $e->getMessage());
			}
		}

		if (($conf['type'] ?? '') == 'webview') {
			// Même chokepoint, même principe de filtrage que go2rtc
			// ci-dessus - voir cloudflareTunnelRegistrationNeeded().
			$action = self::cloudflareTunnelRegistrationNeeded($previousConf, $conf);
			if ($action == 'register') {
				try {
					$hostname = CloudflareTunnel::registerRoute($widgetId, $conf['localUrl']);
					// Persisté sur la conf DE CE WIDGET (comme localUrl) - un
					// second config::save ciblé plutôt que de retarder le
					// premier plus haut, pour ne pas bloquer la sauvegarde du
					// widget lui-même si l'appel au service tunnel échoue.
					$conf['cloudflareTunnelHostname'] = $hostname;
					config::save('widget::' . $widgetId, $conf, self::$_plugin_id);
				} catch (Exception $e) {
					JCLog::error('CloudflareTunnel registerRoute error : ' . $e->getMessage());
				}
			} elseif ($action == 'unregister') {
				CloudflareTunnel::unregisterRoute($widgetId);
				unset($conf['cloudflareTunnelHostname']);
				config::save('widget::' . $widgetId, $conf, self::$_plugin_id);
			}
		}

		return $widgetId;
	}

	public static function removeWidget($idToRemove = '') {
		if (!$idToRemove) {
			JCLog::warning('Removing widget(s) -- no data received -- abort');
			return;
		}

		if (is_array($idToRemove)) {
			JCLog::info('Removing widget(s) -- data received : (array) ' . json_encode($idToRemove));
			$arrayIdToRemove = $idToRemove;
		} else {
			JCLog::info('Removing widget -- data received : (int) ' . json_encode($idToRemove));
			$arrayIdToRemove = array($idToRemove);
		}


		// remove the widget ID inside json file config of each JC equipement
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			$apiKey = $eqLogic->getConfiguration('apiKey');
			if ($apiKey !=  '') {
				$eqLogic->forEachSession(function ($eq) use ($arrayIdToRemove) {
					$eq->removeWidgetConf($arrayIdToRemove);
				});
			}
		}

		// remove the widget ID inside widgets of a widget (favourite, group, ...)
		$allWidgets = self::getAllConfigurations();
		JCLog::info('all widget : ' . json_encode($allWidgets));
		foreach ($allWidgets as $widget) {
			$hasChanged = false;
			$conf = $widget['conf'];

			if (!array_key_exists('widgets', $conf) && !array_key_exists('moreWidgets', $conf)) {
				continue;
			}

			if (isset($conf['widgets'])) {
				foreach ($conf['widgets'] as $index => $obj) {

					if (in_array($obj['id'],  $arrayIdToRemove)) {
						JCLog::info('removing obj id [widgets] : ' .  $obj['id'] . ' at index ' . $index . ' for parent ' . $widget['id']);
						unset($conf['widgets'][$index]);
						$hasChanged = true;
					}
				}
				$conf['widgets'] = array_values($conf['widgets']);
			}

			if (isset($conf['moreWidgets'])) {
				foreach ($conf['moreWidgets'] as $index => $obj) {

					if (in_array($obj['id'],  $arrayIdToRemove)) {
						JCLog::info('removing obj id [moreWidgets] : ' .  $obj['id'] . ' at index ' . $index . ' for parent ' . $widget['id']);
						unset($conf['moreWidgets'][$index]);
						$hasChanged = true;
					}
				}
				$conf['moreWidgets'] = array_values($conf['moreWidgets']);
			}

			if ($hasChanged) self::saveConfig($conf, str_replace('widget::', '', $widget['id']));
		}

		foreach ($arrayIdToRemove as $idToRemove) {
			// go2rtc : désenregistre le flux avant suppression, sinon une entrée
			// orpheline reste indéfiniment dans la config go2rtc pour un widget
			// qui n'existe plus. Appel sans risque même si le widget n'était pas
			// en webrtcEnabled (unregisterStream() est un no-op si le stream
			// n'existe pas).
			$removedConf = self::getConfiguration($idToRemove, '', null);
			if (in_array($removedConf['type'] ?? '', array('camera', 'frigate'))) {
				try {
					Go2rtc::unregisterStream($idToRemove);
				} catch (Exception $e) {
					JCLog::error('go2rtc unregisterStream error : ' . $e->getMessage());
				}
			}
			if (($removedConf['type'] ?? '') == 'webview' && self::webviewNeedsTunnel($removedConf ?? array())) {
				CloudflareTunnel::unregisterRoute($idToRemove, true);
			}
			self::removeWidgetConf('widget::' . $idToRemove);
		}

		return;
	}

	public static function removeWidgetConf($idToRemove) {
		JCLog::debug('removing widget id : ' . $idToRemove);
		self::remove($idToRemove, self::$_plugin_id);
	}

	public static function duplicateWidget($widgetId) {

		JCLog::debug('duplicating widget id : ' . $widgetId);
		$configInit = self::getConfiguration($widgetId);

		$newId = self::incrementIndex();
		$configInit['id'] = $newId;

		self::saveConfig($configInit, $newId);
		return $newId;
	}

	public static function countWidgetByEq() {

		// init an array with all available widget Id
		$allWidgets = self::getAllConfigurations();
		$widgetList = array();
		foreach ($allWidgets as $widget) {
			if (!array_key_exists($widget['id'], $widgetList))  $widgetList[$widget['id']] = 0;

			if (array_key_exists('widgets', $widget)) {
				foreach ($widget['widgets'] as $sousWidget) {
					if (!array_key_exists($sousWidget['id'], $widgetList)) {
						$widgetList[$sousWidget['id']] = 0;
					}
				}
			}
		}

		$unexistingId = array();
		/** @var JeedomConnect $eqLogic */
		foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
			if ($eqLogic->getIsEnable()) {

				$eqLogic->forEachSession(function ($eq) use (&$widgetList, &$unexistingId) {
					$conf = $eq->getConfig(true);

					foreach ($conf['payload']['widgets'] ?? array() as $key => $value) {
						// multi-Jeedom: a widget of another Jeedom is not a widget of this one
						if (JeedomConnect::isRemoteWidget($value)) continue;
						if (array_key_exists($value['id'], $widgetList)) {
							$widgetList[$value['id']]++;
						} else {
							array_push($unexistingId, $value['id']);
						}
					}
				});
			} else {
				JCLog::debug('Equipment excluded because disable : ' . $eqLogic->getName() . ' [' . $eqLogic->getId() . ']');
			}
		}

		$onlyUnused  = array_filter($widgetList, function ($k) {
			return $k == 0;
		});

		JCLog::debug('final result count : ' . json_encode($widgetList));
		JCLog::debug('onlyUnused   : ' . json_encode(array_keys($onlyUnused)));
		JCLog::debug('list of unexisting widget Id : ' . json_encode($unexistingId));

		return array('count' => $widgetList, 'unused' => array_keys($onlyUnused), 'unexisting' => $unexistingId);
	}

	public static function uploadWidgetConf($dataJson) {
		JCLog::debug('uploading widgets conf');

		try {

			foreach ($dataJson as $conf) {
				JCLog::debug(' import key => ' . $conf['key'] . ' // value ==> ' . json_encode($conf['value']));

				if (!is_int($conf['value'])) $conf['value'] = json_encode($conf['value']);

				config::save($conf['key'], $conf['value'], self::$_plugin_id);
			}

			return true;
		} catch (Exception $e) {
			JCLog::error('Unable to upload config file : ' . $e->getMessage());
			throw new Exception("Error avec l'import");
		}
	}

	public static function exportWidgetConf() {
		$export_file = JeedomConnect::$_config_dir . "export_Widgets.json";

		$result = array();

		$maxId = self::getMaxIndex();
		array_push($result, array('key' => 'index::max', 'value' => intval($maxId)));

		$allWidgets = self::getAllConfigurations();

		foreach ($allWidgets as $widget) {
			array_push($result, array('key' => $widget['key'], 'value' => $widget['conf']));
		}

		try {
			JCLog::debug('Saving widgets conf file : ' . $export_file);
			$resultFinal = JeedomConnectUtils::addTypeInPayload($result, 'JC_EXPORT_WIDGETS_DATA');

			//saving file
			file_put_contents($export_file, json_encode($resultFinal, JSON_PRETTY_PRINT));

			//return data
			return $resultFinal;
		} catch (Exception $e) {
			JCLog::error('Unable to write file : ' . $e->getMessage());
		}
	}

	public static function exportWidgetCustomConf() {
		$export_file = JeedomConnect::$_config_dir . "export_custom_data_Widgets.json";

		$allCustomData = config::searchKey('customData::', 'JeedomConnect');

		$result = array();
		foreach ($allCustomData as $item) {
			array_push($result, array('key' => $item['key'], 'value' => $item['value']));
		}

		try {
			JCLog::debug('Saving  custom widgets conf file : ' . $export_file);
			$resultFinal = JeedomConnectUtils::addTypeInPayload($result, 'JC_EXPORT_CUSTOM_DATA');

			//saving file
			file_put_contents($export_file, json_encode($resultFinal, JSON_PRETTY_PRINT));

			//return data
			return $resultFinal;
		} catch (Exception $e) {
			JCLog::error('Unable to write file : ' . $e->getMessage());
		}
	}

	/**
	 * @param string $oldApiKey 
	 * @param array $newApiKey 
	 * @param bool $removeOld 
	 * @return bool
	 */
	public static function copyCustomData($oldApiKey, $newApiKey, $removeOld = false, $exact = false) {
		JCLog::debug('Copying custom data from ' . $oldApiKey . ' to ' . json_encode($newApiKey));

		// $exact: only this config key (one session); otherwise <apiKey> also matches the keys of the
		// other sessions (<apiKey>-<sessionId>), all copied (new api key)
		$prefix = 'customData::' . $oldApiKey . ($exact ? '::' : '');
		$customData = config::searchKey($prefix, 'JeedomConnect');

		if (!empty($customData)) {
			foreach ($customData as $item) {
				if (strpos($item['key'], $prefix) !== 0) continue;
				foreach ($newApiKey as $api) {
					if ($api == $oldApiKey) continue;
					$newKey = 'customData::' . $api . substr($item['key'], strlen('customData::' . $oldApiKey));
					JCLog::debug(' ******** copying key ' . $item['key'] . ' to ' . $newKey);
					config::save($newKey, $item['value'], 'JeedomConnect');
				}

				if ($removeOld) config::remove($item['key'], 'JeedomConnect');
			}
		}

		return true;
	}

	//***************  EXPERIMENTAL ZONE  =) ****************************/

	public static function replaceTextConfig($widgetId, $searchAndReplace, $reload = true) {
		//$searchAndReplace = array("icon_user.png" => "icon_userSSS.png", "pas_content.png" => "hyper_content.png");

		$widgetSettings = self::getConfiguration($widgetId);
		if (empty($widgetSettings)) {
			JCLog::debug('replaceTextConfig - widgetId ' . $widgetId . ' NOT found');
			return;
		}

		$widgetJC = $widgetSettings['widgetJC'];
		try {
			self::replaceJC($widgetJC, $searchAndReplace);

			self::saveConfig($widgetJC, $widgetId);
			if ($reload) JeedomConnect::checkAllEquimentsAndUpdateConfig($widgetId);
			return;
		} catch (Exception $e) {
			JCLog::error('replaceTextConfig - ' . $e->getMessage());
		}
	}

	public static function replaceJC(&$array, $replaces) {
		foreach ($array as $k => $v) {
			$new_k = self::replaceJC_word($k, $replaces);
			if (is_array($v)) {
				self::replaceJC($v, $replaces);
			} else {
				$v = self::replaceJC_word($v, $replaces);
			}
			$array[$new_k] = $v;
			if ($new_k != $k) {
				unset($array[$k]);
			}
		}
	}

	public static function replaceJC_word($word, $replaces) {
		if (array_key_exists($word, $replaces)) {
			$word = str_replace($word, $replaces[$word], $word);
		}
		return $word;
	}



	public static function checkCmdSetupInWidgets() {
		//get all widgets saved in DB
		$widgetsDb = self::getWidgets();

		// get setup of every type of widget
		$widgetParam = JeedomConnect::getWidgetParam(false);

		$cmdArrayError = array();
		$cmdArrayWarning = array();
		$roomArrayError = array();
		// JCLog::debug(" all widget DB => " . json_encode($widgetsDb));
		foreach ($widgetsDb as $item) {
			$widget = $item['widgetJC'];

			$widgetType = ($widget['type'] == 'component') ? $widget['component'] : $widget['type'];
			$config = $widgetParam[$widgetType];
			foreach ($config['options'] as $option) {
				// will check only the cmd data
				if (!in_array($option['category'], array("cmd", "cmdList"))) {
					continue;
				}

				if ($option['category'] == "cmd") {
					if (array_key_exists($option['id'], $widget)) {
						$cmdWidgetId = $widget[$option['id']]['id'] ?: null;
						$cmdStatus = self::isCmd($cmdWidgetId, $widget['id']);
						if ($cmdStatus == -1 && !in_array($widget['id'], $cmdArrayError)) {
							$cmdArrayError[] = $widget['id'];
						} elseif ($cmdStatus == -2 && !in_array($widget['id'], $cmdArrayWarning)) {
							$cmdArrayWarning[] = $widget['id'];
						}
					}
				} elseif ($option['category'] == "cmdList") {
					// actions, modes, persons...
					if (is_array($widget[$option['id']] ?? null)) {
						foreach ($widget[$option['id']] as $action) {
							$cmdWidgetId = ($action['id'] ?? null) ?: null;
							$cmdStatus = self::isCmd($cmdWidgetId, $widget['id']);
							if ($cmdStatus == -1 && !in_array($widget['id'], $cmdArrayError)) {
								$cmdArrayError[] = $widget['id'];
							} elseif ($cmdStatus == -2 && !in_array($widget['id'], $cmdArrayWarning)) {
								$cmdArrayWarning[] = $widget['id'];
							}
						}
					}
				}
			}

			// checking room
			if (key_exists('room', $widget) && $widget['room'] != 'global' && $widget['type'] != 'component') {
				$obj = jeeObject::byId($widget['room']);
				// JCLog::debug("checking room => " . $widget['room'] . " // result :" . json_encode($obj));
				if ($obj == '') $roomArrayError[] = $widget['id'];
			}

			// checking moreInfos
			if (key_exists('moreInfos', $widget)) {
				foreach ($widget['moreInfos'] as $info) {
					$cmdWidgetId = $info['id'] ?: null;
					$cmdStatus = self::isCmd($cmdWidgetId, $widget['id']);
					if ($cmdStatus == -1 && !in_array($widget['id'], $cmdArrayError)) {
						$cmdArrayError[] = $widget['id'];
					} elseif ($cmdStatus == -2 && !in_array($widget['id'], $cmdArrayWarning)) {
						$cmdArrayWarning[] = $widget['id'];
					}
				}
			}
		}

		// JCLog::debug(' ## all errors :    ' . json_encode($cmdArrayError));
		return array($cmdArrayError, $cmdArrayWarning, $roomArrayError);
	}


	/**
	 * Check if a cmd exist and/or if the equipment linked is enabled
	 *
	 * @param int $id
	 * @return boolean  -1 if cmd does not exist, -2 is equipment does not exist or is disable, 0 otherwise
	 */
	public static function isCmd($id, $widgetId = null) {

		if (!is_null($id)) {
			$widget = is_null($widgetId) ? '' : ' on widget ' . $widgetId;

			/** @var cmd $cmd */
			$cmd = cmd::byId($id);
			if (!is_object($cmd)) {
				JCLog::warning('cmdId [' . $id . '] does not exist' . $widget);
				return -1;
			}
			/** @var eqLogic $eqLogic  */
			$eqLogic = $cmd->getEqLogic();
			if (!is_object($eqLogic)) {
				JCLog::warning('equipment of cmdId [' . $id . '] does not exist' . $widget);
				return -2;
			}
			if (!$eqLogic->getIsEnable()) {
				JCLog::warning('equipment hosting cmd "' . $cmd->getHumanName() . '" [' . $id . '] is disable' . $widget);
				return -2;
			}
		}
		return 0;
	}


	/**
	 * function to migration DB item from string(json) to real json 
	 * without img element (beta 1.7.1)
	 *
	 * @return void
	 */
	public static function migrateWidgetsConfig() {
		$allWidgetsDb = self::getWidgets('all', true, false, false);

		foreach ($allWidgetsDb as $widget) {

			JCLog::debug('will migrate widget =>' . json_encode($widget));
			JeedomConnectWidget::updateWidgetConfig(json_decode($widget['widgetJC']['widgetJC'], true), false);
		}

		config::save('migration::widgetsConfig', 'done', 'JeedomConnect');
	}
}
