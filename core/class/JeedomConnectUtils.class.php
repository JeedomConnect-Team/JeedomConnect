<?php

/* * ***************************Includes********************************* */

class JeedomConnectUtils {

    public static function getCustomPathIcon(JeedomConnect $eqLogic) {
        $plugin = plugin::byId('JeedomConnect');

        $platform = $eqLogic->getConfiguration('platformOs');
        $standardIcon = $plugin->getPathImgIcon();

        if ($platform == '') return $standardIcon;

        $path_parts = pathinfo($standardIcon);
        $extension = $path_parts['extension'];
        $extensionSize = strlen($extension) + 1;
        $finalIcon = substr($standardIcon, 0, $extensionSize * -1) . '_' . $platform . '.' . $extension;

        if (!file_exists($finalIcon)) return $standardIcon;

        return $finalIcon;
    }

    public static function isCoreGreaterThan($version = '0.0.0') {
        $update = update::byTypeAndLogicalId('core', 'jeedom');
        if (is_object($update)) {
            $currentVersion =  $update->getLocalVersion();
            return version_compare($currentVersion, $version, ">");
        }

        return  false;
    }

    public static function getInstallDetails($str = false): string {

        $infoPlugin = '<b>Jeedom Core</b> : ' . config::byKey('version', 'core', '#NA#') . ' (' . config::byKey('core::branch') . ')<br/>';
        $infoPlugin .= '<b>DNS Jeedom</b> : ' . (self::hasDNSConnexion() ? 'oui ' : 'non') . '<br/><br/>';

        $daemon_info = JeedomConnect::deamon_info();

        $infoPlugin .= '<b>Statut Démon</b> : ' . ($daemon_info['state'] == 'ok' ? 'Démarré ' : 'Stoppé') . ' (' . ($daemon_info['last_launch'] ?? 'NA') . ')<br/>';
        $infoPlugin .= JeedomConnect::getConfigForCommunity(false);

        if ($str) {
            $infoPlugin = br2nl('< Ajoutez un titre puis rédigez votre question/problème ici, sans effacer les infos de config indiquées ci-dessous ><br/><br/><br/><br/>--- <br/>**Mes infos de config** : <br/>```<br/>' . $infoPlugin . '```');
            $infoPlugin = str_replace(array('<b>', '</b>', '&nbsp;'), array('', '', ' '), $infoPlugin);
        }

        return $infoPlugin;
    }

    public static function getCommunityUrl() {

        $installDetail = JeedomConnectUtils::getInstallDetails(true);

        /** @var plugin $plugin */
        $plugin = plugin::byId('JeedomConnect');

        $communitUrl = 'https://community.jeedom.com';
        $ressource = '/new-topic?';

        $data = array(
            'category' => 'plugins/' . $plugin->getCategory(),
            'tags' => 'plugin-' . $plugin->getId(),
            'body' => $installDetail
        );


        $query = http_build_query($data);

        $url = $communitUrl . $ressource . $query;

        return $url;
    }

    public static function getUserInfo($userId) {

        /** @var user $user */
        $user = user::byId($userId);
        if (!is_object($user)) {
            return 'NA';
        }

        $userProfil = $user->getProfils();
        $return = ($userProfil == 'admin') ? 'PA' : ($userProfil == 'restrict' ? 'PR' : 'PU');

        $return .= $user->getOptions('localOnly') ? 'L' : '';

        return $return;
    }

    /**
     * @param plugin $pluginObj
     * @return array
     */
    public static function getPluginDetails($pluginObj) {

        $update = update::byLogicalId($pluginObj->getId());
        $item = array();
        $item['pluginId'] =  $update->getLogicalId();
        $item['name'] = $pluginObj->getName();
        $item['img'] = $pluginObj->getPathImgIcon();
        $item['changelogLink'] =  $pluginObj->getChangelog();
        $item['docLink'] =  $pluginObj->getDocumentation();
        $item['doNotUpdate'] = $update->getConfiguration('doNotUpdate') == 1;
        $item['pluginType'] = $update->getConfiguration('version');
        $item['currentVersion'] =  $update->getLocalVersion();
        $item['updateVersion'] = $update->getRemoteVersion();
        $item['isActive'] = $pluginObj->isActive() == "1";
        $item['logFiles'] = $pluginObj->getLogList();

        return $item;
    }

    public static function getCmdForGenericType($genericTypes, $eqLogicId = null) {
        $cmds = cmd::byGenericType($genericTypes, $eqLogicId);
        // JCLog::debug("found:" . count($cmds));

        $results = array();
        foreach ($cmds as $cmd) {
            $eqLogic = $cmd->getEqLogic();
            if ($eqLogic->getIsEnable() == 0) continue;
            $results[$eqLogic->getId()]['name'] = $eqLogic->getName();
            $results[$eqLogic->getId()]['room'] = $eqLogic->getObject() ? $eqLogic->getObject()->getName() : 'none';
            $results[$eqLogic->getId()]['roomId'] = $eqLogic->getObject() ? $eqLogic->getObject()->getId() : null;
            $results[$eqLogic->getId()]['cmds'][] = array(
                'id' => $cmd->getId(),
                'humanName' => '#' . $cmd->getHumanName() . '#',
                'name' => $cmd->getName(),
                'logicalId' => $cmd->getLogicalId(),
                'type' => $cmd->getType(),
                'subType' => $cmd->getSubType(),
                'generic_type' => $cmd->getGeneric_type(),
                'minValue' => $cmd->getConfiguration('minValue'),
                'maxValue' => $cmd->getConfiguration('maxValue'),
                'unit' => $cmd->getUnite(),
                'value' => $cmd->getValue(),
                'icon' => self::getIconAndColor($cmd->getDisplay('icon'))
            );
            // JCLog::debug("cmd:{$eqLogic->getId()}/{$eqLogic->getName()}-{$cmd->getId()}/{$cmd->getName()}");
        }

        // JCLog::debug('temp results:' . count($results) . '-' . json_encode($results));
        return $results;
    }

    public static function getGenericType($widgetConfig) {
        $genericTypes = array();
        foreach ($widgetConfig['options'] as $option) {
            if (isset($option['generic_type']) && $option['generic_type'] != '') {
                $genericTypes[] = $option['generic_type'];
                $genericTypes = array_merge($genericTypes, $option['generic_type_alt'] ?? array());
            }
        }
        return array_values(array_unique($genericTypes));
    }

    /**
     * Command of an equipment for a widget option: the first one with its generic type, or the one
     * with a preferred logicalId when several share it (weather plugins: temperature, its variation
     * and the hourly forecast are all WEATHER_TEMPERATURE), else with another generic type used by
     * some plugins (generic_type_alt)
     *
     * @param array $cmds
     * @param array $option
     * @return array|null
     */
    private static function findCmdForOption($cmds, $option) {
        foreach (array_merge(array($option['generic_type']), $option['generic_type_alt'] ?? array()) as $genericType) {
            $found = array_values(array_filter($cmds, function ($cmd) use ($genericType) {
                return $cmd['generic_type'] == $genericType;
            }));
            if (count($found) == 0) continue;
            foreach ($option['logicalIds'] ?? array() as $logicalId) {
                foreach ($found as $cmd) {
                    if (($cmd['logicalId'] ?? '') == $logicalId) return $cmd;
                }
            }
            return $found[0];
        }
        return null;
    }

    /**
     * return an array of widget of type $_widget_Type with commands matching the corresponding generic type
     *
     * @param string $_widget_Type
     * @param array $_widgetConf
     * @param array $_cmd_GenType
     * @return array
     */
    public static function createAutoWidget($_widget_Type, $_widgetConf, $_cmd_GenType) {

        $result = array();
        foreach ($_cmd_GenType as $eqLogicId => $eqLogicConfig) {
            $current = array();
            $current['enable'] = true;
            $current['type'] = $_widget_Type;
            $current['room'] = intval($eqLogicConfig['roomId']);
            $current['name'] = $eqLogicConfig['name'];

            foreach ($_widgetConf['options'] as $option) {
                if (isset($option['category']) && isset($option['generic_type'])) {
                    if ($option['category'] == 'cmd') {
                        $cmd = self::findCmdForOption($eqLogicConfig['cmds'], $option);
                        if ($cmd !== null) {
                            unset($cmd['logicalId']);
                            $current[$option['id']] = $cmd;
                        }
                    }
                    if ($option['category'] == 'cmdList') {
                        $cmdList = [];
                        foreach ($eqLogicConfig['cmds'] as $cmds) {
                            if ($cmds['generic_type'] != $option['generic_type']) continue;
                            unset($cmds['logicalId']);
                            array_push($cmdList, $cmds);
                        }
                        if (count($cmdList) > 0) {
                            $current[$option['id']] = $cmdList;
                        }
                    }
                }
            }

            array_push($result, $current);
        }
        // JCLog::debug('temp createAutoWidget:' .  json_encode($result));
        return $result;
    }

    public static function filterWidgetsWithStrictMode($results, $eqLogicId, $widgetConfig) {
        $isStrict = config::byKey('isStrict', 'JeedomConnect', true);
        foreach ($results as $eqLogicId => $eqLogicConfig) {
            // JCLog::debug("checking eqLogic {$eqLogicId}/{$eqLogicConfig['name']}");
            $requiredCmdWithGenericTypeInConfig = false;
            $requiredCmdWithGenericTypeFound = false;
            foreach ($widgetConfig['options'] as $option) {
                if (isset($option['generic_type']) && isset($option['required']) && $option['required'] == true) {
                    $requiredCmdWithGenericTypeInConfig = true;
                    // JCLog::debug("checking {$option['generic_type']}");
                    $requiredCmdWithGenericTypeFound = false;
                    foreach ($eqLogicConfig['cmds'] as $cmds) {
                        if ($cmds['generic_type'] == $option['generic_type']) {
                            $requiredCmdWithGenericTypeFound = true;
                            break;
                        }
                    }
                    if ($isStrict && !$requiredCmdWithGenericTypeFound) {
                        // JCLog::debug("Strict mode and could not find a required cmd with generic type {$option['generic_type']} for eqLogic {$eqLogicId}/{$eqLogicConfig['name']}, removing it from results");
                        unset($results[$eqLogicId]);
                        break;
                    }
                }
            }
            if (!$isStrict && $requiredCmdWithGenericTypeInConfig && !$requiredCmdWithGenericTypeFound) {
                // JCLog::debug("Could not find ANY required cmd with generic type {$option['generic_type']} for eqLogic {$eqLogicId}/{$eqLogicConfig['name']}, removing it from results");
                unset($results[$eqLogicId]);
            }
        }

        return $results;
    }


    public static function widgetAlreadyExistWithRequiredCmd($allGeneratedWidgets, $widgetConfig) {
        $allExistingWidgets = JeedomConnectWidget::getWidgets('all', false, true);
        // JCLog::debug("All existing widgets currently : " . json_encode($allExistingWidgets));

        $cmdsWithGenType = array();
        foreach ($widgetConfig['options'] as $config) {
            if (key_exists('generic_type', $config) && in_array($config['category'], array('cmd', 'cmdList'))) {
                array_push($cmdsWithGenType, $config['id']);
            }
        }
        // JCLog::debug("All required Cmds id : " . json_encode($cmdsWithGenType));

        foreach ($allGeneratedWidgets as $key => $generatedWidget) {
            if (count($cmdsWithGenType) == 0) {
                // JCLog::debug("no required cmds found -- skipped control");
                $generatedWidget['alreadyExist'] = false;
            } else {
                // JCLog::debug("will check for generatedWidget " . json_encode($generatedWidget));
                foreach ($allExistingWidgets as $widget) {
                    $allCmdAlreadyUsed = true;
                    foreach ($cmdsWithGenType as $cmd) {
                        // JCLog::debug("will check for {$cmd} : generated=>" . ($generatedWidget[$cmd]['id'] ?? 'none') . ' // widget=>' . ($widget[$cmd]['id'] ?? 'none'));
                        if (isset($generatedWidget[$cmd]['id']) && $generatedWidget[$cmd]['id'] != ($widget[$cmd]['id'] ?? 'none')) {
                            $allCmdAlreadyUsed = false;
                            // JCLog::debug(" -- return false !");
                            break;
                        }
                    }
                    if ($allCmdAlreadyUsed) {
                        // JCLog::debug(" -- same id found !!");
                        // JCLog::debug(" ** generatedWidget already exist with widget id " . $widget['id']);
                        $generatedWidget['alreadyExist'] = true;
                        break;
                    }
                    $generatedWidget['alreadyExist'] = false;
                }
            }
            $allGeneratedWidgets[$key] = $generatedWidget;
        }
        // JCLog::debug("all generated final ==> " . json_encode($allGeneratedWidgets));
        return $allGeneratedWidgets;
    }

    public static function generateWidgetWithGenType($_widget_type, $_eqLogicId) {

        if ($_widget_type == null) return null;

        $widgetConfigParam = JeedomConnect::getWidgetParam(false, array($_widget_type));
        $widgetConfig = $widgetConfigParam[$_widget_type] ?? null;

        if ($widgetConfig == null) return null;

        $genericTypes = JeedomConnectUtils::getGenericType($widgetConfig);
        if ($genericTypes == null) return null;

        $cmdGeneric = JeedomConnectUtils::getCmdForGenericType($genericTypes, $_eqLogicId);

        $widgetsAvailable = JeedomConnectUtils::filterWidgetsWithStrictMode($cmdGeneric, $_eqLogicId, $widgetConfig);

        $generatedWidgets = JeedomConnectUtils::createAutoWidget($_widget_type, $widgetConfig, $widgetsAvailable);

        $result = JeedomConnectUtils::widgetAlreadyExistWithRequiredCmd($generatedWidgets, $widgetConfig);
        // JCLog::debug('generateWidgetWithGenType => ' . count($result) . '-' . json_encode($result));

        return $result;
    }

    public static function getIconAndColor($iconClass) {
        $newIconClass = trim(preg_replace('/ icon_(red|yellow|blue|green|orange)/', '', $iconClass));
        $matches = array();
        preg_match('/(.*)class=\"(.*)\"(.*)/', $iconClass, $matches);

        if (count($matches) > 3) {
            list($iconType, $iconImg) = explode(" ", $matches[2], 2);
            $iconType = ($iconType == 'icon') ? 'jeedom' : 'fa';
            $iconImg = ($iconType == 'fa') ? trim(str_replace('fa-', '', $iconImg)) : trim($iconImg);

            preg_match('/(.*) icon_(.*)/', $iconImg, $matches);
            $color = '';
            if (count($matches) > 2) {
                switch ($matches[2]) {
                    case 'blue':
                        $color = '#0000FF';
                        break;
                    case 'yellow':
                        $color = '#FFFF00';
                        break;
                    case 'orange':
                        $color = '#FFA500';
                        break;
                    case 'red':
                        $color = '#FF0000';
                        break;
                    case 'green':
                        $color = '#008000';
                        break;
                    default:
                        $color = '';
                        break;
                }
                $iconImg = trim(str_replace('icon_' . $matches[2], '', $iconImg));
            }

            return array('icon' => $newIconClass, 'source' => $iconType, 'name' => $iconImg, 'color' => $color);
        }

        return array('icon' => $newIconClass, 'source' => '', 'name' => '', 'color' => '');
    }

    // Un seul canal depuis la 1.31.0 (plus de version bêta, plugin comme application) : les branches
    // beta et master du market portent la même version, le canal choisi dans Jeedom ne change plus rien.
    public static function getLinks() {

        $linksData = json_decode(file_get_contents(JeedomConnect::$_plugin_info_dir . 'links.json'), true);

        foreach ($linksData as $key => $item) {
            if ((strpos($item['id'], 'donate') !== false) && file_exists(JeedomConnect::$_plugin_info_dir . 'partiallink')) {
                unset($linksData[$key]);
                continue;
            }

            if ($item['id'] == 'changelog') {
                $item['link'] .= "stable";
                $linksData[$key] = $item;
                continue;
            }
        }

        usort($linksData, function ($a, $b) {
            return $a['index'] <=> $b['index'];
        });
        // JCLog::debug('result : ' .  json_encode($linksData));

        return $linksData;
    }

    public static function getFileContent($path) {

        if (!file_exists($path)) {
            JCLog::error('File not found  : ' . $path);
            return null;
        }

        $content = file_get_contents($path);

        if (is_json($content)) {
            return json_decode($content, true);
        }

        return $content;
    }

    public static function createListOption($data, $dict) {

        $list = '';
        foreach ($data as $item) {
            $val = $dict[$item] ?? $item;
            $list .= $item . '|' . $val . ';';
        }
        $list = ($list != '') ? substr($list, 0, -1) : '';

        return $list;
    }

    /**
     * @return array
     */
    public static function getTimelineFolders() {
        $folders = array("main" => "Principal");

        $custom = array();
        foreach ((timeline::listFolder()) as $folder) {
            if ($folder == 'main') continue;
            array_push($custom, $folder);
        }
        if (count($custom) > 0) {
            $folders['custom'] = $custom;
        }

        return $folders;
    }

    /**
     * @param string $folder
     * @return array
     */
    public static function getTimelineEvents($folder = 'main', $userId = null) {

        $return = array();
        $user = user::byId($userId) ?: null;
        /** @var array<timeline> $events */
        $events = timeline::byFolder($folder);
        foreach ($events as $event) {
            // hasRight method available with core 4.2
            if (method_exists($event, 'hasRight') && !$event->hasRight($user)) {
                continue;
            }
            $info = self::getTimelineEventDetails($event);
            if ($info != null) {
                $return[] = $info;
            }
        }
        return $return;
    }

    /**
     * @param timelime $event
     * @return array
     */
    public static function getTimelineEventDetails($event) {
        $return = array();
        $return['date'] = $event->getDatetime();
        $d = DateTime::createFromFormat('Y-m-d H:i:s', $event->getDatetime());
        $return['timestamp'] = $d->getTimestamp();
        $return['type'] = $event->getType();
        $return['folder'] = $event->getFolder();

        switch ($event->getType()) {
            case 'cmd':
                $cmd = cmd::byId($event->getLink_id());
                if (!is_object($cmd)) {
                    return null;
                }
                $eqLogic = $cmd->getEqLogic();
                $object = $eqLogic->getObject();
                $return['object'] = is_object($object) ? $object->getName() : 'aucun';
                $return['name'] = $cmd->getName();
                $return['isHistorized'] = $cmd->getIsHistorized() == "1";

                $return['id'] = $cmd->getId();
                $return['cmdtype'] = $cmd->getType();
                $return['plugin'] = $eqLogic->getEqType_name();
                $return['eqLogic'] = $eqLogic->getName();

                if ($cmd->getType() == 'info') {
                    $return['value'] = $event->getOptions('value');
                }
                break;

            case 'scenario':
                $scenario = scenario::byId($event->getLink_id());
                if (!is_object($scenario)) {
                    return null;
                }
                $object = $scenario->getObject();
                $return['object'] = is_object($object) ? $object->getName() : 'aucun';

                $return['name'] = $scenario->getName();
                $return['id'] = $scenario->getId();

                $pattern = '/\<(.*)\> /i';
                $trigger = preg_replace($pattern, '', $event->getOptions('trigger'));
                $return['trigger'] =  $trigger;
                break;
        }
        return $return;
    }

    /**
     * @param string $plugin
     * @return array
     */
    public static function getJeedomMessages($plugin = '') {
        $nbMessage = message::nbMessage();
        $messages = array();

        if ($nbMessage != 0) {
            if ($plugin == '') {
                $messages = utils::o2a(message::all());
            } else {
                $messages = utils::o2a(message::byPlugin($plugin));
            }
        }

        return array('nbMessages' => $nbMessage, 'messages' => $messages);
    }

    /**
     * @param string|null $messageId
     * @return array|Exception
     */
    public static function removeJeedomMessage($messageId = null) {

        if ($messageId == 'all') return message::removeAll();

        $message = message::byId($messageId);
        if (!is_object($message) || is_null($messageId)) {
            throw new Exception(__('Message inconnu. Vérifiez l\'ID', __FILE__));
        }
        $message->remove();

        return true;
    }

    /**
     * @param array $payload
     * @param string $type
     * @return array
     */
    public static function addTypeInPayload($payload, $type) {
        $result = array(
            'type' => $type,
            'payload' => $payload
        );

        return $result;
    }

    /**
     * @param int $nbBytes
     * @return string
     */
    public static function generateApiKey($nbBytes = 16) {
        return bin2hex(random_bytes($nbBytes));
    }

    /**
     *
     * Copy a folder and his content to another place
     *
     * @param string $src path of the current folder to copy
     * @param string $dst path with the final folder name where copy has to be done
     * @return void
     */
    public static function recurse_copy($src, $dst, $ext = '*') {
        $dir = opendir($src);
        @mkdir($dst, 0755, true);
        while (false !== ($file = readdir($dir))) {
            if (($file != '.') && ($file != '..')) {
                if (is_dir($src . '/' . $file)) {
                    self::recurse_copy($src . '/' . $file, $dst . '/' . $file);
                } else {
                    $fileInfo = pathinfo($file);
                    if ($ext != '*' && $fileInfo['extension'] != $ext) continue;
                    copy($src . '/' . $file, $dst . '/' . $file);
                }
            }
        }
        closedir($dir);
    }

    /**
     *
     * Allow to remove a folder contening files
     *
     * @param string $src path of the current folder to copy
     * @param string $dst path with the final folder name where copy has to be done
     * @return void
     */
    public static function delTree($dir) {
        $files = @scandir($dir);
        if ($files === false) return true;
        foreach (array_diff($files, array('.', '..')) as $file) {
            (is_dir("$dir/$file")) ? self::delTree("$dir/$file") : @unlink("$dir/$file");
        }
        return @rmdir($dir);
    }


    public static function getCmdName(array $cmdIds, bool $full_name = false): array {

        $result = array();
        foreach ($cmdIds as $id) {
            $cmd = cmd::byId($id);
            if (is_object($cmd)) {
                if ($full_name) {
                    array_push($result, $cmd->getHumanName());
                } else {
                    array_push($result, $cmd->getName());
                }
            }
        }

        return $result;
    }


    public static function hideSensitiveData(string $log, string $type): string {

        $defaultSizeKept = 10;

        $keysSensitive = array(
            "main" => array(
                "userHash" => $defaultSizeKept,
                "password" => 0
            ),
            "pluginConfig" => array(
                "httpUrl" => 12,
                "wsAddress" => 12
            ),

        );

        $logArray = json_decode($log, true);
        $tab = ($type == 'send') ? 'payload' : 'params';

        foreach ($keysSensitive as $key => $value) {

            foreach ($value as $item => $indice) {
                $strSearched =  ($logArray[$item] ?? null) ?: ($logArray[$tab][$item] ?? null) ?: ($logArray[$tab][$key][$item] ?? null);
                if (is_null($strSearched) || empty($strSearched)) continue;

                // JCLog::debug('found key ' . $key . ' + item ' . $item . ' => ' . $strSearched);
                $sizeValue = strlen($strSearched) - $indice;
                $newValue = $sizeValue >= 0 ? substr_replace($strSearched, str_repeat('*', $sizeValue), $sizeValue * -1) : $strSearched;

                // JCLog::debug('  will replace ' . $strSearched . ' , by : ' . $newValue);
                $log = str_replace(json_encode($strSearched), json_encode($newValue), $log);
            }
        }
        return $log;
    }

    private static function isImgFile($extension) {
        return in_array($extension, array('gif', 'jpeg', 'jpg', 'png', 'wepb'));
    }

    private static function isVideoFile($extension) {
        return in_array($extension, array('avi', 'mpeg', 'mpg', 'mkv', 'mp4', 'mpe'));
    }

    /**
     * Identifier of the equipment that can be shared with the app without revealing its api key.
     * Multi-Jeedom: a phone signed in to several Jeedoms (or several equipments of one Jeedom) finds
     * with it which of them a notification comes from. Also sent in WELCOME (sourceId).
     *
     * @param JeedomConnect $eqLogic
     * @return string 16 hex characters, the same for a given api key
     */
    public static function getSourceId($eqLogic) {
        return substr(hash('sha256', 'jc-source|' . $eqLogic->getConfiguration('apiKey')), 0, 16);
    }

    public static function getNotifData($data, $eqLogic) {
        // title and body
        if (($data['payload']['title'] == '' && $data['payload']['message'] == '') ||
            ($data['payload']['title'] == '[Jeedom] Message de test')
        ) {
            $data['payload']['title'] = '<span style="color: #4caf50;"><b>Message test</b></span> &#128576;';
            $data['payload']['message'] = '&#127881; Tout est <span style="color: #ffffff; background-color: #9c27b0"><i>personnalisable</i></span> dans <a href="https://jeedomconnect-team.github.io/jc-doc/docs/documentation/intro">JeeConnect</a> ! &#127881;';
            if (!isset($data['payload']['actions'])) {
                $data['payload']['actions'] = array(
                    array(
                        "name" => "Yeah !",
                        "id" => "test",
                        "type" => "cancel"
                    )
                );
            }
            if (empty($data['payload']['image'])) {
                $data['payload']['image'] = array("source" => "jc", "name" => "favorites.webp");
            }
        }

        if (!is_null($data['payload']['answer']) &&  empty($data['payload']['title'])) {
            $data['payload']['title'] = "Question de " . config::byKey('name', 'core', 'Jeedom');
        }

        // files url
        if (isset($data["payload"]["files"])) {
            $httpUrl = config::byKey('httpUrl', 'JeedomConnect', network::getNetworkAccess('external'));
            $userHash = user::byId($eqLogic->getConfiguration('userId'))->getHash();

            foreach ($data["payload"]["files"] as &$file) {
                $extension = pathinfo($file, PATHINFO_EXTENSION);
                $filePath = $httpUrl . "/core/php/downloadFile.php?apikey=" . $userHash . "&pathfile=" . $file;
                if (self::isImgFile($extension) || self::isVideoFile($extension)) {
                    $filePath .= "&t=" . round(microtime(true) * 10000);
                }
                $file = $filePath;
            }
            unset($file);
        }

        // iOS category
        if ($eqLogic->getConfiguration('platformOs') == 'ios') {
            // actionsData
            $actionsData = array();
            //Notifs actions
            if (isset($data['payload']['actions']) && count($data['payload']['actions']) > 0 &&  is_null($data['payload']['answer'])) {
                foreach ($data['payload']['actions'] as $action) {
                    array_push($actionsData, array(
                        "id" => $action["id"],
                        "title" => $action["name"],
                        "type" => $action["type"]
                    ));
                }
            }
            //Ask actions
            if (!is_null($data['payload']['answer']) && count($data['payload']['answer']) > 0) {
                $actionsData = array(array(
                    "title" => "Répondre",
                    "id" => $data['payload']["cmdId"],
                    "input" => true,
                    "type" => "askReply"
                ));
                foreach ($data['payload']['answer'] as $action) {
                    array_push($actionsData, array(
                        "id" => $action,
                        "title" => $action,
                        "type" => "askReply"
                    ));
                }
            }

            //Actions navigate to page
            if ($data['payload']["options"] != null && isset($data['payload']["options"]["gotoPageId"])) {
                $pageId = intval($data['payload']["options"]["gotoPageId"]);
                $config = $eqLogic->getConfig(true);
                $actionName = "";
                $tabIndex = array_search($pageId, array_column($config['payload']["tabs"] ?? array(), "id"));
                if ($tabIndex !== false) {
                    $actionName = "Page " . $config['payload']["tabs"][$tabIndex]["name"];
                } else {
                    $sectionIndex = array_search($pageId, array_column($config['payload']["sections"] ?? array(), "id"));
                    if ($sectionIndex !== false) {
                        $actionName = "Page " . $config['payload']["sections"][$sectionIndex]["name"];
                    } else {
                        $roomIndex = array_search($pageId, array_column($config['payload']["rooms"] ?? array(), "id"));
                        if ($roomIndex !== false) {
                            $actionName = "Page " . $config['payload']["rooms"][$roomIndex]["name"];
                        }
                    }
                }
                if ($actionName != "") {
                    array_push($actionsData, array(
                        "id" => 'gotoPageId',
                        "title" => $actionName,
                        "foreground" => true
                    ));
                }
            }

            if ($data['payload']["options"] != null && isset($data['payload']["options"]["gotoWidgetId"])) {
                $config = $eqLogic->getGeneratedConfigFile();
                $widgetId = $data['payload']["options"]["gotoWidgetId"];
                $widgetIndex = array_search($widgetId, array_column($config['payload']["widgets"] ?? array(), "widgetId"));
                if ($widgetIndex !== false) {
                    array_push($actionsData, array(
                        "id" => 'gotoWidgetId',
                        "title" => "Widget " .  $config['payload']["widgets"][$widgetIndex]["name"],
                        "foreground" => true
                    ));
                }
            }

            $data["payload"]["category"] = array(array(
                "id" => $data['payload']["id"],
                "actions" => $actionsData,
                // CarPlay only shows the notifications of the categories that allow it (iOS 18.4+)
                "allowInCarPlay" => !empty($data['payload']['car'])
            ));
        }


        return $data;
    }

    public static function getIosPostData($data) {
        //clean body and title cause html not supported in native notif
        $display_options = array(
            "title" => $data['payload']["title"] == $data['payload']["message"] ? "" : trim(urldecode(html_entity_decode(strip_tags($data['payload']["title"])))),
            "body" => trim(urldecode(html_entity_decode(strip_tags($data['payload']["message"]), ENT_QUOTES)))
        );

        $display_options["ios"] = array(
            "categoryId" => $data['payload']["id"],
            "timestamp" => $data['payload']["time"] * 1000,
            "sound" => "default"
        );

        if ($data['payload']["critical"] == true) {
            $display_options["ios"]["critical"] = true;
            if ($data['payload']["criticalVolume"] != null) {
                $display_options["ios"]["criticalVolume"] = $data['payload']["criticalVolume"];
            } else {
                $display_options["ios"]["criticalVolume"] = 0.9;
            }
        }

        if (isset($data["payload"]["files"]) && count($data["payload"]["files"]) > 0) {
            $attachments = [];
            foreach ($data["payload"]["files"] as $url) {
                array_push($attachments, array(
                    "url" => $url
                ));
            }
            $display_options["ios"]["attachments"] = $attachments;
        }

        $display_options["data"] = array(
            "extraData" => json_encode(array(
                "actions" => $data['payload']["category"][0]["actions"],
                "notificationId" => $data['payload']["id"],
                "otherAskCmdId" => $data['payload']["otherAskCmdId"],
                "options" => $data['payload']["options"],
                // multi-Jeedom: the app answers / opens the page on the Jeedom the notification comes from
                "jcSource" => $data['payload']["jcSource"] ?? null
            ))
        );

        return $display_options;
    }

    public static function startsWith($haystack, $needle) {
        $length = strlen($needle);
        return substr($haystack, 0, $length) === $needle;
    }


    public static function getFiles($folder, $recursive = false, $isRelativePath = true, $prefixe = null) {
        $dir = $isRelativePath ? __DIR__ . '/../../../..' . $folder : $folder;
        $result = array();
        try {
            if (is_dir($dir)) {
                $dh = new DirectoryIterator($dir);
                foreach ($dh as $item) {
                    if (!$item->isDot() && substr($item, 0, 1) != '.') {
                        if (!$item->isDir()) {
                            if ($prefixe != null && !self::startsWith($item->getBasename(), $prefixe)) continue;
                            array_push($result, array(
                                'path' =>  realpath($item->getPathname()),
                                'timestamp' => $item->getMTime()
                            ));
                        } else if ($recursive) {
                            $subFolderFiles = self::getFiles(realpath($item->getPathname()), true, false);
                            $result = array_merge($result, $subFolderFiles);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            JCLog::error($e->getMessage());
        }

        return  $result;
    }

    /**
     * Return if the connexion uses a jeedom DNS 
     *
     * @return boolean
     */
    public static function hasDNSConnexion() {
        $url = config::byKey('httpUrl', 'JeedomConnect', network::getNetworkAccess('external'));
        if ((strpos($url, 'jeedom.com') !== false || strpos($url, 'eu.jeedom.link')) !== false) {
            return true;
        }

        return false;
    }


    public static function addCronItems() {
        self::addCronCheckDaemon();
        self::addCronRemoveBackupFiles();
    }

    /**
     * Add a task on jeedom crontab every monday to check if daemon is required
     *
     * @return void
     */
    private static function addCronCheckDaemon() {
        $cron = cron::byClassAndFunction('JeedomConnect', 'checkDaemon');
        if (!is_object($cron)) {
            $cron = new cron();
            $cron->setClass('JeedomConnect');
            $cron->setFunction('checkDaemon');
        }
        $cron->setEnable(1);
        $cron->setDeamon(0);
        $cron->setSchedule('0 0 * * 1');
        $cron->setTimeout(5);
        $cron->save();

        JeedomConnect::checkDaemon();
    }

    private static function addCronRemoveBackupFiles() {
        $cron = cron::byClassAndFunction('JeedomConnect', 'removeBackupFiles');
        if (!is_object($cron)) {
            $cron = new cron();
            $cron->setClass('JeedomConnect');
            $cron->setFunction('removeBackupFiles');
        }
        $cron->setEnable(1);
        $cron->setDeamon(0);
        $cron->setSchedule('0 23 * * *');
        $cron->setTimeout(5);
        $cron->save();
    }

    public static function removeCronItems() {
        try {
            $crons = cron::searchClassAndFunction('JeedomConnect', 'checkDaemon');
            if (is_array($crons)) {
                foreach ($crons as $cron) {
                    $cron->remove();
                }
            }

            $crons = cron::searchClassAndFunction('JeedomConnect', 'removeBackupFiles');
            if (is_array($crons)) {
                foreach ($crons as $cron) {
                    $cron->remove();
                }
            }
        } catch (Exception $e) {
        }
    }


    /**
     * Return distance between 2 coordinates. If 2nd is not defined, by default get the one from JC, or if not defined the one from jeedom, or if not defined Paris
     *
     * @param int $lat1
     * @param int $lon1
     * @param int $lat2
     * @param int $lon2
     * @return int
     */
    public static function getDistance($lat1, $lon1, $lat2 = null, $lon2 = null) {
        //by default the one from JC, or the one from jeedom, or Paris
        if (is_null($lat2) || is_null($lon2)) {
            list($lon2, $lat2) = self::getJcCoordinates();
        }

        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) +  cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        // rounding can give slightly more than 1 for identical points : acos would return NAN
        $dist = acos(max(-1, min(1, $dist)));
        $dist = rad2deg($dist);
        $dist = ($dist * 60 * 1.1515) * 1609.344;
        return floor($dist);
    }

    public static function getJcCoordinates() {
        list($lngDefault, $latDefault) = JeedomConnectUtils::getDefaultCoordinates();

        $lng = config::bykey('longitude', 'JeedomConnect', config::bykey('info::longitude', 'core', $lngDefault));
        $lat = config::bykey('latitude', 'JeedomConnect', config::bykey('info::latitude', 'core', $latDefault));

        return array($lng, $lat);
    }

    public static function getDefaultCoordinates() {
        $lng = 2.349903;
        $lat = 48.852969;

        return array($lng, $lat);
    }

    public static function orderWidget($widgetArray, $orderBy) {
        switch ($orderBy) {
            case 'name':
                usort($widgetArray, function ($a, $b) {
                    return strcmp(strtolower($a['nameDisplayed'] ?: $a['name']),  strtolower($b['nameDisplayed'] ?: $b['name']));
                });
                break;

            case 'type':
                usort($widgetArray, function ($a, $b) {
                    if (strtolower($a['type']) ==  strtolower($b['type'])) {
                        return strcmp(strtolower($a['nameDisplayed'] ?: $a['name']),  strtolower($b['nameDisplayed'] ?: $b['name']));
                    }
                    return strcmp(strtolower($a['type']),  strtolower($b['type']));
                });
                break;

            default:
                usort($widgetArray, function ($a, $b) {
                    if (strtolower($a['roomName']) ==  strtolower($b['roomName'])) {
                        return strcmp(strtolower($a['nameDisplayed'] ?: $a['name']),  strtolower($b['nameDisplayed'] ?: $b['name']));
                    }
                    return strcmp(strtolower($a['roomName']),  strtolower($b['roomName']));
                });
                break;
        }
        return $widgetArray;
    }

    /**
     * Retrieve the list of files into a dir, order by modification time
     *
     * @param string $dir
     * @param string $prefix
     * @return mixed
     */
    public static function scan_dir($dir, $prefix = null, $withTime = false) {
        $ignored = array('.', '..', '.htaccess');

        $files = array();
        foreach (scandir($dir) as $file) {
            if (in_array($file, $ignored)) continue;
            if (!is_null($prefix) && !preg_match('/^' . $prefix . '.*$/', $file)) continue;
            $files[$file] = filemtime($dir . '/' . $file);
        }

        arsort($files);
        if (!$withTime) $files = array_keys($files);

        return ($files) ? $files : false;
    }

    /**
     * Check backup files for the application preference, and remove oldest ones if necessary
     *
     * @return void
     */
    public static function removeBackupFiles() {
        $_backup_dir = JeedomConnect::$_backup_dir;
        $prefix = 'appPref';

        if (!is_dir($_backup_dir))  return;

        $keepMaxCount = config::byKey('bkpCount', 'JeedomConnect', 'all');
        if ($keepMaxCount == 'all') {
            JCLog::trace('removeBackupFiles - no remove because setup to keep them all');
            return;
        }

        /**
         * @param JeedomConnect $eqLogic
         */
        foreach (JeedomConnect::getAllJCequipment() as $eqLogic) {
            $eqDir = $_backup_dir . $eqLogic->getConfiguration('apiKey') . '/';
            if (!is_dir($eqDir)) continue;

            $files = JeedomConnectUtils::scan_dir($eqDir, $prefix);
            JCLog::trace('all files =>' . json_encode($files));
            if (is_array($files) && count($files)  > 0) {
                $countFiles = count($files);
                // JCLog::debug('file count : ' . $countFiles . ' - keeping max : ' . $keepMaxCount);
                if ($countFiles  <= $keepMaxCount) continue;

                for ($i = $keepMaxCount; $i < $countFiles; $i++) {
                    JCLog::trace('removing old backup file : ' . $files[$i]);
                    unlink($eqDir . $files[$i]);
                }
            }
        }

        return;
    }

    /**
     * return detail of cmd type info from a list of cmd Ids
     *
     * @param array $cmdsIds
     * @param boolean $withType
     * @return void
     */
    public static function getCmdInfoDataIds($cmdsIds, $withType = true) {
        $returnType = 'SET_CMD_INFO';

        $payload = array();

        foreach ($cmdsIds as $cmdId) {
            $cmd_info = self::getCmdInfoDataDetails($cmdId);
            if (!is_null($cmd_info)) array_push($payload, $cmd_info);
        }

        return (!$withType) ? $payload : self::addTypeInPayload($payload, $returnType);
    }

    /**
     * Value of a command that can be sent to the app: invalid UTF-8 characters are replaced (a single
     * one made the whole answer impossible to encode) and the command is named in the log
     *
     * @param mixed $value
     * @param int|string $cmdId
     * @return mixed
     */
    public static function validCmdValue($value, $cmdId) {
        if (!is_string($value) || mb_check_encoding($value, 'UTF-8')) return $value;

        $cmd = cmd::byId($cmdId);
        JCLog::warning('Invalid characters (not UTF-8) in the value of the command '
            . (is_object($cmd) ? $cmd->getHumanName() : '') . ' [' . $cmdId . '], replaced');
        return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    public static function getCmdInfoDataDetails($cmdId) {
        $cmd = cmd::byId($cmdId);
        if (!is_object($cmd)) return null;

        $state = $cmd->getCache(array('valueDate', 'collectDate', 'value'));

        $cmd_info = array(
            'id' => (string) $cmd->getId(),
            'value' => self::validCmdValue($state['value'], $cmdId),
            'modified' => strtotime($state['valueDate']),
            'collectDate' => strtotime($state['collectDate']),
            'history' => self::getHistoryValueInfo($cmd->getId())
        );
        // JCLog::debug('getCmdInfoDataDetails result => ' . json_encode($cmd_info));
        return $cmd_info;
    }

    public static function getCmdValues($cmdIds) {
        $data = array();

        foreach ($cmdIds as $cmdId) {
            $cmd = cmd::byId($cmdId);
            if (is_object($cmd)) {
                $data[$cmdId] = self::validCmdValue($cmd->execCmd(), $cmdId);
            }
        }
        return array('data' => $data);
    }

    public static function getInfosCmdIds($widget) {

        switch ($widget['type']) {
            case 'alarm':
                $cmdIds = array($widget['enableInfo']['id'] ?? null, $widget['modeInfo']['id'] ?? null);
                break;

            case 'camera':
                $cmdIds = array($widget['snapshotUrlInfo']['id'] ?? null);
                break;

            case 'brightness':
            case 'frontgate':
            case 'garage':
            case 'lock':
            case 'siren':
            case 'generic-info-binary':
            case 'generic-info-string':
            case 'generic-info-numeric':
            case 'generic-slider':
            case 'generic-switch':
            case 'humidity':
            case 'pir':
            case 'plug':
            case 'power':
            case 'shutter':
            case 'single-light-switch':
            case 'temperature':
            case 'door':
            case 'window':
            case ($widget['type'] == 'component' && $widget['component'] == 'slider'):
            case ($widget['type'] == 'component' && $widget['component'] == 'switch'):
                // case ($widget['type'] == 'component' && $widget['component'] == 'text'):
                $cmdIds = array($widget['statusInfo']['id'] ?? null);
                break;

            case 'weather':
                $cmdIds = array($widget['tempInfo']['id'] ?? null, $widget['statusInfo']['id'] ?? null);
                break;

            case 'energy':
                $cmdIds = array();
                foreach (self::$_energyPowers as $key) $cmdIds[] = $widget[$key]['id'] ?? null;
                break;

            case 'tempo':
                $cmdIds = array($widget['todayInfo']['id'] ?? null, $widget['tomorrowInfo']['id'] ?? null, $widget['nowInfo']['id'] ?? null);
                break;

            case 'air-quality':
                $cmdIds = array();
                foreach (array('co2Info', 'aqiInfo', 'pm25Info', 'pm10Info', 'vocInfo', 'coInfo') as $key) $cmdIds[] = $widget[$key]['id'] ?? null;
                break;

            case 'fan':
                $cmdIds = array($widget['statusInfo']['id'] ?? null, $widget['speedInfo']['id'] ?? null, $widget['modeInfo']['id'] ?? null);
                break;

            case 'water-heater':
                $cmdIds = array($widget['statusInfo']['id'] ?? null, $widget['tempInfo']['id'] ?? null);
                break;

            case 'humidifier':
                $cmdIds = array($widget['statusInfo']['id'] ?? null, $widget['humidityInfo']['id'] ?? null, $widget['tankInfo']['id'] ?? null);
                break;

            case 'valve':
            case 'counter':
                $cmdIds = array($widget['statusInfo']['id'] ?? null);
                break;

            case 'presence':
                $cmdIds = is_array($widget['persons'] ?? null) ? array_column($widget['persons'], 'id') : array();
                break;

            case 'calendar':
                $cmdIds = is_array($widget['calendars'] ?? null) ? array_column($widget['calendars'], 'id') : array();
                break;

            case 'timer':
                $cmdIds = array($widget['remainingInfo']['id'] ?? null, $widget['stateInfo']['id'] ?? null);
                break;

            case 'robot':
                $cmdIds = array();
                foreach (array('statusInfo', 'dockInfo', 'chargingInfo', 'errorInfo', 'batteryInfo') as $key) $cmdIds[] = $widget[$key]['id'] ?? null;
                break;

            case 'tv-remote':
                $cmdIds = array($widget['statusInfo']['id'] ?? null, $widget['appInfo']['id'] ?? null, $widget['channelInfo']['id'] ?? null);
                break;

            case 'single-light-dim':
                $cmdIds = array($widget['statusInfo']['id'] ?? null, $widget['brightInfo']['id'] ?? null);
                break;

            case 'single-light-color':
                $cmdIds = array($widget['statusInfo']['id'] ?? null, $widget['brightInfo']['id'] ?? null, $widget['colorInfo']['id'] ?? null);
                break;

            case 'air-con':
                $cmdIds = array($widget['setpointInfo']['id'] ?? null, $widget['statusInfo']['id'] ?? null);
                break;

            case 'thermostat':
                $cmdIds = array($widget['setpointInfo']['id'] ?? null, $widget['modeInfo']['id'] ?? null);
                break;

            default:
                $cmdIds = array();
                break;
        }

        $cmdIds = array_filter($cmdIds);
        return array_merge($cmdIds, self::getCmdIdFromText($widget["name"]));
    }

    public static function getCmdIdFromText($text) {
        preg_match_all("/#.*?#/", $text, $match);
        $res = array_map(function ($t) {
            return str_replace("#", "", $t);
        }, $match[0]);
        return $res;
    }

    /**
     * @deprecated please use getExpressionEvaluated function instead
     *
     * @param [type] $text
     * @param [type] $cmdData
     * @return void
     */
    public static function getFormatedText($text, $cmdData) {
        foreach (self::getCmdIdFromText($text) as $id) {
            $text = str_replace("#{$id}#", $cmdData[$id], $text);
        }
        return $text;
    }

    public static function getExpressionEvaluated($expression, $widget) {
        $return = array();
        $scenario = null;
        $expression = str_replace("#room#", self::getRoomName($widget), $expression);
        $myExp = jeedom::fromHumanReadable($expression);
        $return['evaluate'] = scenarioExpression::setTags($myExp, $scenario, true);
        try {
            $return['result'] = evaluate($return['evaluate']);
        } catch (Throwable $e) {
            // the core only catches Exception: a name such as « Salon + cuisine » whose parts become
            // strings makes Symfony throw a TypeError (string + string), which used to end the
            // request with a 500 (car configuration, Device Controls). Keep the name as written.
            JCLog::debug('expression not evaluated, kept as is : ' . $expression . ' => ' . $e->getMessage());
            $return['result'] = $expression;
        }
        if (!is_scalar($return['result'])) $return['result'] = $expression;
        $return['correct'] = 'ok';
        if (trim($return['result']) == trim($return['evaluate'])) {
            $return['correct'] = 'nok';
        }
        return $return;
    }


    public static function getRoomName($widget) {
        if (!array_key_exists('room', $widget)) return "";
        $roomObjet = jeeObject::byId(intval($widget['room']));
        return is_object($roomObjet) ? $roomObjet->getName() : 'Aucun';
    }

    /**
     * Action payload of a widget action cmd (execCmd + options + challenge)
     *
     * @param array|null $action widget action ('id', 'options', 'confirm', 'secure', 'pwd')
     * @return array|null null when the widget has no command there (optional command not set)
     */
    public static function getActionCmd($action) {
        // key_exists on null is a TypeError on PHP 8: one widget without one of its commands made
        // the whole car configuration / Device Controls list fail with a 500
        if (!is_array($action) || ($action['id'] ?? null) === null || $action['id'] === '') return null;
        $res = array(
            'action' => 'execCmd',
            'cmdId' =>  $action['id']
        );
        if (key_exists('options', $action) && $action['options'] != null)
            $res['options'] = $action['options'];
        if (key_exists('confirm', $action) && $action['confirm']) {
            $res['challenge'] = "ACK";
        } else if ((key_exists('secure', $action) && $action['secure']) || (key_exists('pwd', $action) && $action['pwd'])) {
            $res['challenge'] = "PIN";
        }
        return $res;
    }

    /**
     * State of a garage door, same rules as the app (entities/jeedom.ts garageState): 0 / 1, the values of
     * the generic types documentation (252 closing, 253 stopped, 254 opening, 255 open), a position
     * (2..99 %) or a text (open, closed, opening, closing)
     * @return array status ('on' = not closed, 'off', null unknown) and statusText
     */
    public static function getGarageState($value, $invert = false) {
        if ($value === null || $value === '') return array('status' => null, 'statusText' => '');
        $res = function ($status, $text) {
            return array('status' => $status, 'statusText' => $text);
        };
        if (!is_numeric($value)) {
            $text = mb_strtolower(strval($value));
            if (preg_match('/closing|fermeture|en fermant/u', $text)) return $res('on', 'Fermeture...');
            if (preg_match('/opening|ouverture|en ouvrant/u', $text)) return $res('on', 'Ouverture...');
            if (preg_match('/stop|arr[êe]t|partial|entrouv/u', $text)) return $res('on', 'Entrouvert');
            if (preg_match('/clos|ferm|^off$|^false$/u', $text)) return $res('off', 'Fermé');
            if (preg_match('/open|ouvert|^on$|^true$/u', $text)) return $res('on', 'Ouvert');
            return $res(null, '');
        }
        $number = floatval($value);
        if ($invert && $number <= 1) $number = $number > 0 ? 0 : 1;
        if ($number == 252) return $res('on', 'Fermeture...');
        if ($number == 253) return $res('on', 'Entrouvert');
        if ($number == 254) return $res('on', 'Ouverture...');
        if ($number <= 0) return $res('off', 'Fermé');
        return $res('on', ($number > 1 && $number < 99) ? 'Ouvert ' . round($number) . ' %' : 'Ouvert');
    }

    /** powers of an energy widget (its energies of the day are only shown by the app) */
    public static $_energyPowers = array('homeInfo', 'solarInfo', 'batteryInfo', 'batteryChargeInfo', 'gridInfo', 'gridExportInfo');

    /**
     * Energy widget in one line: "Maison 1.2 kW · Solaire 2.4 kW · Injection 0.9 kW". Same rules as the
     * app (entities/energy.ts): positive = towards the house, the consumption computed when it isn't
     * measured. Rounded (10 W, then 0.1 kW): these values change all the time.
     *
     * @param array $widget
     * @param array $cmdData values by cmd id
     * @return string
     */
    public static function getEnergyText($widget, $cmdData) {
        $watts = function ($key) use ($widget, $cmdData) {
            $value = $cmdData[$widget[$key]['id'] ?? ''] ?? null;
            if (!is_numeric($value)) return null;
            $unit = trim($widget[$key]['unit'] ?? '');
            return floatval($value) * (stripos($unit, 'k') === 0 ? 1000 : (strpos($unit, 'M') === 0 ? 1000000 : 1));
        };
        $signed = function ($towards, $away, $inverted) {
            if ($away !== null) return abs($towards ?? 0) - abs($away);
            return $towards === null ? null : ($inverted ? -$towards : $towards);
        };
        $text = function ($power) {
            $power = round(abs($power), -1);
            return $power < 1000 ? $power . ' W' : round($power / 1000, 1) . ' kW';
        };
        $solar = $watts('solarInfo');
        if ($solar !== null) $solar = max(0, $solar);
        $battery = $signed($watts('batteryInfo'), $watts('batteryChargeInfo'), !empty($widget['batteryInverted']));
        $grid = $signed($watts('gridInfo'), $watts('gridExportInfo'), !empty($widget['gridInverted']));
        $home = $watts('homeInfo');
        if ($home !== null) $home = abs($home);
        elseif ($grid !== null) $home = max(0, ($solar ?? 0) + ($battery ?? 0) + $grid);
        if ($grid === null && $home !== null) $grid = $home - ($solar ?? 0) - ($battery ?? 0);

        $texts = array();
        if ($home !== null) $texts[] = 'Maison ' . $text($home);
        if ($solar !== null) $texts[] = 'Solaire ' . $text($solar);
        // grid alone: it is what the house uses
        if ($grid !== null && abs($grid) >= 10 && ($grid < 0 || $solar !== null || $battery !== null)) {
            $texts[] = ($grid > 0 ? 'Soutirage ' : 'Injection ') . $text($grid);
        }
        return implode(' · ', $texts);
    }

    /**
     * Tempo widget in one line: "Bleu · HC · demain rouge". Same rules as the app (entities/tempo.ts):
     * the period from its command, else from the time (off-peak from 22 h to 6 h); before 6 h the
     * color billed is yesterday's, unknown without that command.
     *
     * @param array $widget
     * @param array $cmdData values by cmd id
     * @return string
     */
    public static function getTempoText($widget, $cmdData) {
        $value = function ($key) use ($widget, $cmdData) {
            return strtoupper(trim(strval($cmdData[$widget[$key]['id'] ?? ''] ?? '')));
        };
        $color = function ($text) {
            if (preg_match('/BLEU|BLUE|JB\b|^1$/', $text)) return 'bleu';
            if (preg_match('/BLAN|WHITE|JW\b|^2$/', $text)) return 'blanc';
            if (preg_match('/ROUG|\bRED\b|JR\b|^3$/', $text)) return 'rouge';
            return '';
        };
        $period = function ($text) {
            if (preg_match('/\bHC|CREUSE|OFF.?PEAK/', $text)) return 'HC';
            return preg_match('/\bHP|PLEINE|PEAK/', $text) ? 'HP' : '';
        };
        $today = $value('todayInfo');
        $now = !empty($widget['nowInfo']['id']) ? $value('nowInfo') : ($period($today) != '' ? $today : '');
        $hour = intval(date('G'));
        $texts = array(
            ucfirst($color($now) ?: ($hour < 6 ? '' : $color($today))),
            $period($now) ?: ($hour < 6 || $hour >= 22 ? 'HC' : 'HP'),
        );
        $tomorrow = $color($value('tomorrowInfo'));
        if ($tomorrow != '') $texts[] = 'demain ' . $tomorrow;
        return implode(' · ', array_filter($texts, 'strlen'));
    }

    /** types described by getDeviceState */
    public static $_deviceTypes = array('air-quality', 'fan', 'water-heater', 'humidifier', 'valve', 'presence', 'timer', 'counter', 'tv-remote', 'robot');

    /**
     * State of the widget types of entities/devices.ts, entities/air.ts and entities/robot.ts in the app, in words, for the
     * car and the Device Controls. Same rules as the app: keep both in sync.
     *
     * @param array $widget
     * @param array|null $cmdData values by cmd id
     * @return array status ('on', 'off', null when unknown or without meaning) and statusText
     */
    public static function getDeviceState($widget, $cmdData) {
        $value = function ($key) use ($widget, $cmdData) {
            $cmd = $widget[$key] ?? null;
            $res = is_array($cmd) ? ($cmdData[$cmd['id'] ?? ''] ?? '') : '';
            // inverted like in the app (useWidget)
            if (!empty($cmd['invert']) && is_numeric($res)) {
                if (($cmd['subType'] ?? '') == 'binary') return 1 - $res;
                if (($cmd['subType'] ?? '') == 'numeric') return (floatval($cmd['maxValue'] ?? 0) ?: 100) - $res;
            }
            return is_bool($res) ? intval($res) : trim(strval($res));
        };
        $number = function ($key) use ($value) {
            $res = $value($key);
            return is_numeric($res) ? floatval($res) : null;
        };
        $amount = function ($key, $unit = '') use ($widget, $number) {
            $res = $number($key);
            if ($res === null) return '';
            $unit = strval($widget[$key]['unit'] ?? '') ?: $unit;
            return round($res, abs($res) >= 100 ? 0 : 1) . ($unit == '' || mb_substr($unit, 0, 1) == '°' ? '' : ' ') . $unit;
        };
        $running = function ($res) {
            if ($res === '' || $res === null) return null;
            if (is_numeric($res)) return floatval($res) > 0;
            return !preg_match('/\boff\b|\barr[êe]t|[ée]teint|stop|veille|idle|standby|repos|inacti|false|ferm[ée]|closed|\bnon\b/iu', $res);
        };
        $status = function ($on) {
            return $on === null ? null : ($on ? 'on' : 'off');
        };
        $join = function (...$texts) {
            return implode(' · ', array_filter($texts, 'strlen'));
        };
        $fraction = function ($key, $action = array()) use ($widget, $number) {
            $res = $number($key);
            if ($res === null) return null;
            $bound = function ($name, $default) use ($widget, $key, $action) {
                foreach (array($action, $widget[$key] ?? array()) as $cmd) {
                    if (is_numeric($cmd[$name] ?? null)) return floatval($cmd[$name]);
                }
                return $default;
            };
            $min = $bound('minValue', 0);
            $max = $bound('maxValue', 100);
            return $max == $min ? 0 : max(0, min(1, ($res - $min) / ($max - $min)));
        };

        switch ($widget['type']) {
            case 'air-quality':
                list($level, $main) = self::getAirLevel($widget, $value);
                if ($main === null) return array('status' => null, 'statusText' => '');
                $names = array('co2Info' => 'CO₂', 'aqiInfo' => 'Indice', 'pm25Info' => 'PM2.5', 'pm10Info' => 'PM10', 'vocInfo' => 'COV', 'coInfo' => 'CO');
                $units = array('co2Info' => 'ppm', 'pm25Info' => 'µg/m³', 'pm10Info' => 'µg/m³', 'coInfo' => 'ppm');
                $levels = array('Bon', 'Moyen', 'Dégradé', 'Mauvais', 'Très mauvais');
                return array('status' => null, 'statusText' => $join($level === null ? '' : $levels[$level],
                    $names[$main] . ' ' . ($amount($main, $units[$main] ?? '') ?: $value($main))));

            case 'fan':
                $speedKey = !empty($widget['speedInfo']['id']) ? 'speedInfo' : ((($widget['statusInfo']['subType'] ?? '') == 'numeric' && !empty($widget['speedAction']['id'])) ? 'statusInfo' : null);
                $on = $running($value('statusInfo'));
                if ($on === null && $speedKey != null) $on = $running($value($speedKey));
                if ($on === null) return array('status' => null, 'statusText' => $value('modeInfo'));
                $speed = '';
                $part = $speedKey == null ? null : $fraction($speedKey, $widget['speedAction'] ?? array());
                if ($on && $part) {
                    $min = floatval($widget['speedAction']['minValue'] ?? ($widget[$speedKey]['minValue'] ?? 0));
                    $max = floatval(is_numeric($widget['speedAction']['maxValue'] ?? null) ? $widget['speedAction']['maxValue'] : (is_numeric($widget[$speedKey]['maxValue'] ?? null) ? $widget[$speedKey]['maxValue'] : 100));
                    $steps = round(($max - $min) / ((floatval($widget['speedAction']['step'] ?? 0) ?: floatval($widget[$speedKey]['step'] ?? 0)) ?: 1));
                    $speed = $steps >= 2 && $steps <= 6 ? 'Vitesse ' . round($part * $steps) : round($part * 100) . ' %';
                }
                return array('status' => $status($on), 'statusText' => !$on ? 'Arrêté' : ($join($value('modeInfo'), $speed) ?: 'En marche'));

            case 'water-heater':
                $res = $value('statusInfo');
                $off = is_numeric($res) ? floatval($res) <= 0 : preg_match('/arr[êe]t|off|[ée]teint/iu', $res) && !preg_match('/chauf|chaud|heat/iu', $res);
                $heating = is_numeric($res) ? floatval($res) > 0 : preg_match('/chauf|chaud|heat/iu', $res);
                return array(
                    'status' => $res === '' ? null : ($off ? 'off' : 'on'),
                    'statusText' => $join($amount('tempInfo', '°C'), $res === '' ? '' : ($heating ? 'Chauffe' : ($off ? 'Arrêté' : 'En veille')))
                );

            case 'humidifier':
                $dry = ($widget['kind'] ?? '') == 'dehumidifier';
                $on = $running($value('statusInfo'));
                $alert = false;
                if (($widget['tankInfo']['subType'] ?? '') == 'numeric') {
                    $level = $fraction('tankInfo');
                    $alert = $level !== null && ($dry ? $level >= 0.95 : $level <= 0.05);
                } else {
                    $alert = $running($value('tankInfo')) === true;
                }
                return array('status' => $status($on), 'statusText' => $join($amount('humidityInfo', '%'),
                    $alert ? ($dry ? 'Réservoir plein' : 'Réservoir vide') : ($on === null ? '' : (!$on ? 'Arrêté' : ($dry ? 'Déshumidifie' : 'Humidifie')))));

            case 'valve':
                $res = $value('statusInfo');
                if ($res === '') return array('status' => null, 'statusText' => '');
                $part = ($widget['statusInfo']['subType'] ?? '') == 'numeric' && !empty($widget['positionAction']['id'])
                    ? $fraction('statusInfo', $widget['positionAction'])
                    : (is_numeric($res) ? ($res <= 0 ? 0 : ($res > 1 && $res < 99 ? $res / 100 : 1)) : ($running($res) ? 1 : 0));
                return array(
                    'status' => $part > 0 ? 'on' : 'off',
                    'statusText' => $part <= 0.005 ? 'Fermée' : ($part >= 0.995 ? 'Ouverte' : 'Ouverte ' . round($part * 100) . ' %')
                );

            case 'presence':
                $known = 0;
                $home = array();
                $first = '';
                foreach (is_array($widget['persons'] ?? null) ? $widget['persons'] : array() as $person) {
                    $res = trim(strval($cmdData[$person['id'] ?? ''] ?? ''));
                    if ($res === '' || preg_match('/^(unknown|unavailable|inconnu|none|null)$/i', $res)) continue;
                    if (!empty($person['invert']) && is_numeric($res)) $res = $res > 0 ? 0 : 1;
                    $known++;
                    $here = is_numeric($res) ? floatval($res) > 0
                        : preg_match('/^((à la |a la |at )?(home|maison|domicile|casa)|présente?|presente?|oui|yes|on|true|ici)\b/iu', $res) === 1;
                    if ($here) $home[] = $person['name'] ?? '';
                    $away = is_numeric($res) || preg_match('/^(not[ _]home|away|absente?|dehors|ext[ée]rieur|parti|non|no|off|false|out)\b/iu', $res);
                    $first = $here ? 'À la maison' : ($away ? 'Absent' : $res);
                }
                if ($known == 0) return array('status' => null, 'statusText' => '');
                $count = count($home);
                $names = implode(', ', array_filter($home, 'strlen'));
                return array(
                    'status' => $count > 0 ? 'on' : 'off',
                    // who is there rather than a mere count: nothing to open while driving
                    'statusText' => $known == 1 ? $first : ($count == 0 ? 'Maison vide' : ($count == $known ? 'Tout le monde est là' : ($names ?: $count . '/' . $known . ' présents')))
                );

            case 'timer':
                $res = $value('remainingInfo');
                if ($res === '') return array('status' => null, 'statusText' => '');
                if (preg_match('/^\d+(:\d{1,2}){1,2}$/', $res)) {
                    $seconds = array_reduce(explode(':', $res), function ($total, $part) {
                        return $total * 60 + intval($part);
                    }, 0);
                } else {
                    $unit = ($widget['unit'] ?? '') ?: (preg_match('/^m(in|n)?/i', strval($widget['remainingInfo']['unit'] ?? '')) ? 'minutes' : 'seconds');
                    $seconds = is_numeric($res) ? max(0, floatval($res)) * ($unit == 'minutes' ? 60 : 1) : 0;
                }
                if ($seconds <= 0) return array('status' => 'off', 'statusText' => 'Arrêté');
                $state = $value('stateInfo');
                $paused = $state !== '' && (preg_match('/paus/i', $state) || !$running($state));
                // whole minutes: the value of the command, not a live countdown
                $minutes = ceil($seconds / 60);
                $left = $minutes < 60 ? $minutes . ' min' : floor($minutes / 60) . ' h ' . str_pad(strval($minutes % 60), 2, '0', STR_PAD_LEFT);
                return array('status' => 'on', 'statusText' => ($paused ? 'En pause · ' : 'En cours · ') . $left);

            case 'counter':
                $goal = is_numeric($widget['goal'] ?? null) && $widget['goal'] > 0 ? ' / ' . floatval($widget['goal']) : '';
                $res = $number('statusInfo');
                $unit = strval($widget['statusInfo']['unit'] ?? '');
                return array('status' => null, 'statusText' => $res === null ? '' : round($res, 2) . $goal . ($unit == '' ? '' : ' ' . $unit));

            case 'tv-remote':
                $on = $running($value('statusInfo'));
                $channel = $value('channelInfo');
                return array('status' => $status($on), 'statusText' => $on === false ? 'Eteint'
                    : ($join($value('appInfo'), $channel === '' ? '' : 'Chaîne ' . $channel) ?: ($on ? 'Allumé' : '')));

            case 'robot':
                $res = $value('statusInfo');
                $binary = ($widget['statusInfo']['subType'] ?? '') == 'binary'
                    || (($widget['statusInfo']['subType'] ?? '') == 'numeric' && floatval($widget['statusInfo']['maxValue'] ?? 0) == 1);
                $mower = ($widget['kind'] ?? '') == 'mower';
                list($activity, $detail) = self::getRobotActivity($res, $mower, $binary);
                $docked = $running($value('dockInfo'));
                $charging = $running($value('chargingInfo'));
                if ($activity === null || $activity == 'idle') {
                    if ($docked === true || $charging === true) $activity = 'docked';
                    else if ($activity === null && $detail == '' && $docked === false) $activity = 'away';
                }
                $error = self::getRobotError($value('errorInfo'), ($widget['errorInfo']['subType'] ?? '') == 'binary');
                if ($error !== null && ($activity === null || $activity == 'idle' || $activity == 'away')) $activity = 'error';
                if ($charging !== null && in_array($detail, array('', 'charging'))) $detail = $charging ? 'charging' : '';
                $texts = array(
                    'cleaning' => $mower ? 'Tond la pelouse' : 'Nettoie', 'paused' => 'En pause', 'returning' => 'Retourne à sa base', 'idle' => "A l'arrêt",
                    'away' => 'Hors de sa base', 'error' => ($error ?? '') == '' ? 'En erreur' : $error,
                    'docked' => array('charging' => 'En charge', 'emptying' => 'Vide son bac', 'washing' => 'Lave sa serpillière', 'drying' => 'Sèche sa serpillière')[$detail] ?? 'Sur sa base'
                );
                $battery = $number('batteryInfo');
                return array(
                    'status' => $activity === null ? null : $status(in_array($activity, array('cleaning', 'returning', 'away'))),
                    'statusText' => $join($activity === null ? $detail : $texts[$activity], $battery === null ? '' : round($battery) . ' %')
                );
        }
        return array('status' => null, 'statusText' => '');
    }

    /**
     * What a robot vacuum / mower does, from the value of its status command: 0 / 1, a code (Roborock, Xiaomi /
     * Landroid) or words. Same rules as the app (entities/robot.ts): keep both in sync.
     *
     * @return array activity (cleaning, paused, returning, docked, idle, error; null when not known) and detail:
     *               what its base does (charging, emptying, washing, drying), or the value itself when it isn't recognised
     */
    public static function getRobotActivity($value, $mower, $binary) {
        $raw = trim(strval($value));
        if (is_numeric($raw)) {
            $code = floatval($raw);
            if ($binary) return array($code > 0 ? 'cleaning' : 'idle', '');
            if (!$mower && $code >= 6301 && $code <= 6309) return array('cleaning', '');
            $codes = $mower ? array(
                'cleaning' => array(2, 3, 4, 6, 7, 8, 12, 13, 31, 32, 33, 103, 110, 111), 'returning' => array(5, 30, 104),
                'docked' => array(1), 'idle' => array(0), 'paused' => array(34), 'error' => array(9, 10)
            ) : array(
                'cleaning' => array(1, 4, 5, 7, 11, 16, 17, 18, 29, 30, 32), 'returning' => array(6, 15, 26, 6310),
                'docked' => array(8, 14, 22, 23, 25, 33, 34, 100, 202), 'idle' => array(0, 2, 3, 13, 28), 'paused' => array(10), 'error' => array(9, 12, 101)
            );
            foreach ($codes as $activity => $values) {
                if (in_array($code, $values)) {
                    return array($activity, $mower ? '' : (array(8 => 'charging', 22 => 'emptying', 23 => 'washing', 25 => 'washing', 202 => 'drying')[intval($code)] ?? ''));
                }
            }
            return array(null, $raw);
        }
        $text = self::getPlainWords($raw);
        if (preg_match(self::$_robotNothing, $text)) return array(null, '');
        $text = preg_replace(self::$_robotNoError, '', $text);
        $words = array(
            array('/\berr(eur|or)?\b|error|fault|defaut|stuck|bloque|coince|trapped|piege|souleve|lifted|upside|renverse|problem|panne|fail|echec/', 'error'),
            array('/paus|suspend/', 'paused'),
            array('/undocking|leaving|quitte|sortie d/', 'cleaning'),
            array('/undocked|hors (de )?(la |sa )?(base|station)|\b(not|non|pas) (dock|en charge|charg|sur )/', 'idle'),
            array('/retour|return(?!ed)|\bgo(ing)? ?(to |back|home|dock)|docking|homing|rentre|\bhm(usr|mid|post)|(search|cherche).*(home|dock|base|station)|vers (la |sa )?(base|station)/', 'returning'),
            array('/empty|vidage|vidang|\bevac|vide (le|son) (bac|reservoir)|dust collect/', 'docked', 'emptying'),
            array('/^(?=.*(mop|serp|pad|lingett|tampon|mouss)).*(wash|\blav)|^washing$/', 'docked', 'washing'),
            array('/\bdrying|sech/', 'docked', 'drying'),
            array('/(?<!de)(?<!dis)charg/', 'docked', preg_match('/complet|full|termin|charged|fini|100/', $text) ? '' : 'charging'),
            array('/\bbase\b|dock|\bstation(ne)?\b|\bpark|\bhome\b|maison|garage|returned/', 'docked'),
            array('/\bidle|veille|sleep|arret|\bstop|stand ?by|attente|wait|\bpret\b|ready|\boff\b|eteint|termin|complet|finish|\bfini|inacti|repos|disabled|desactiv|restrict/', 'idle'),
            array('/nettoi|nettoy|clean|aspir|vacuum|sweep|balay|mop|serpill|\blav|\btond|tonte|mow|\bcut|coupe|bordure|\bedg|\brun|en cours|en marche|travail|work|operation|\bauto|spot|zone|segment|\broom|mapping|cartogr|\bactive?\b|start|demarr|moving|manual|manuel|\bon\b|\boui\b|\btrue\b/', 'cleaning')
        );
        foreach ($words as $word) {
            if (preg_match($word[0], $text)) return array($word[1], $word[2] ?? '');
        }
        return array(null, $raw);
    }

    /** nothing to say: no error, value not received yet; "no error" in words */
    private static $_robotNothing = '/^(0|none|null|nan|no|non|ok|rien|normal|aucune?|unknown|unavailable|inconnue?|not applicable|)$/';
    private static $_robotNoError = '/\b(no|sans|aucune?|without) (error|erreur|fault|problem|defaut|alarm|alert)[a-z]*/';

    /** accents, case, "_" and "-" apart */
    private static function getPlainWords($value) {
        $text = str_replace(array('à', 'â', 'ä', 'ç', 'é', 'è', 'ê', 'ë', 'î', 'ï', 'ô', 'ö', 'ù', 'û', 'ü'),
            array('a', 'a', 'a', 'c', 'e', 'e', 'e', 'e', 'i', 'i', 'o', 'o', 'u', 'u', 'u'), mb_strtolower(strval($value)));
        return trim(preg_replace('/[_-]+/', ' ', $text));
    }

    /** error of a robot: null = none, '' = without any text */
    private static function getRobotError($value, $binary) {
        $raw = trim(strval($value));
        $text = self::getPlainWords($raw);
        if (preg_match(self::$_robotNothing, $text) || trim(preg_replace(self::$_robotNoError, '', $text)) === '') return null;
        if (!is_numeric($raw)) return $raw;
        return floatval($raw) == 0 ? null : ($binary ? '' : 'Erreur ' . floatval($raw));
    }

    /**
     * Worst level (0 good .. 4 very bad) of an air quality widget and the measure that sets it, same
     * thresholds as the app (entities/air.ts, where their sources are)
     *
     * @return array level (null when no measure has a scale), option id of the measure (null without any value)
     */
    private static function getAirLevel($widget, $value) {
        $bounds = array(
            'co2Info' => array(800, 1000, 1500, INF), 'aqiInfo' => array(50, 100, 150, 200), 'pm25Info' => array(5, 15, 50, 90),
            'pm10Info' => array(15, 45, 120, 195), 'vocInfo' => array(300, 1000, 3000, 10000), 'coInfo' => array(9, 9, 9, 26)
        );
        $worst = null;
        $main = null;
        foreach ($bounds as $key => $limits) {
            $res = $value($key);
            if ($res === '') continue;
            $level = null;
            if (!is_numeric($res)) {
                // an index given as a word; the other measures are numbers
                if ($key != 'aqiInfo') continue;
                foreach (array(
                    4 => '/extr[êe]m|hazard|tr[èe]s (mauvais|d[ée]grad)|very (poor|bad|unhealthy)|heavily/iu',
                    2 => '/d[ée]grad|moyenne? à|for sensitive|lightly|m[ée]diocre/iu', 3 => '/mauvais|poor|\bbad\b|unhealthy/iu',
                    1 => '/moyen|fair|moderate|correct|acceptable/iu', 0 => '/\bbon|good|excellent|fresh/iu'
                ) as $rank => $words) {
                    if (preg_match($words, $res)) {
                        $level = $rank;
                        break;
                    }
                }
            } else {
                $number = floatval($res);
                $unit = str_replace(array('μ', 'µ', '³', ' '), array('u', 'u', '3', ''), mb_strtolower(strval($widget[$key]['unit'] ?? '')));
                $scale = null;
                if ($key == 'aqiInfo') {
                    $max = is_numeric($widget[$key]['maxValue'] ?? null) ? floatval($widget[$key]['maxValue']) : null;
                    $scale = in_array($widget['indexScale'] ?? '', array('atmo', 'aqi')) ? $widget['indexScale']
                        : ($max !== null && $max <= 10 ? 'atmo' : (($max !== null && $max >= 200) || $number > 10 ? 'aqi' : ''));
                } else if ($key == 'vocInfo') {
                    $factors = array('ug/m3' => 1, 'mg/m3' => 1000, 'ppb' => 4.5, 'ppm' => 4500);
                    $number = key_exists($unit, $factors) ? $number * $factors[$unit] : null;
                } else if ($key == 'coInfo') {
                    if ($unit == 'mg/m3') $number = $number / 1.15;
                } else if ($key != 'co2Info' && $unit == 'mg/m3') {
                    $number = $number * 1000;
                }
                if ($scale === 'atmo') {
                    $level = $number >= 1 ? min(intval(round($number)), 5) - 1 : null;
                } else if ($scale !== '' && $number !== null) {
                    $level = count(array_filter($limits, function ($limit) use ($number) {
                        return $number > $limit;
                    }));
                }
            }
            if ($main === null || ($level ?? -1) > ($worst ?? -1)) {
                $worst = $level;
                $main = $key;
            }
        }
        return array($worst, $main);
    }

    /**
     * Page of a "goToPage" action as the app reads it: the id of a menu alone, as typed in the button
     * component, means that menu (114 => pageId=114); any other path is kept (scenarios, widgetId=12...)
     */
    public static function toPagePath($path) {
        $path = trim((string) $path);
        return preg_match('/^\d+$/', $path) ? 'pageId=' . $path : $path;
    }

    /** widget types an app may not know yet: it lists those it knows at each connection (CONNECT widgetTypes) */
    public static $_newWidgetTypes = array('lock', 'garage', 'siren', 'weather', 'energy', 'tempo',
        'air-quality', 'fan', 'water-heater', 'humidifier', 'valve', 'presence', 'timer', 'counter', 'tv-remote', 'calendar', 'robot');

    /**
     * Config sent to a phone whose app is older than some widget types: those widgets are sent as the
     * nearest type it knows (lock, siren: switch, garage door: gate, weather: temperature, energy: power, tempo: text,
     * the others: switch or value) instead of leaving a hole in its pages.
     * Only in the answer: the stored config keeps the real type.
     *
     * @param array $config generated config
     * @param array $known new types the app knows
     * @return array
     */
    public static function adaptConfigToApp($config, $known) {
        $missing = array_diff(self::$_newWidgetTypes, is_array($known) ? $known : array());
        if (count($missing) == 0 || !is_array($config['payload']['widgets'] ?? null)) return $config;
        foreach ($config['payload']['widgets'] as $key => $widget) {
            if (!in_array($widget['type'] ?? '', $missing, true)) continue;
            $config['payload']['widgets'][$key] = self::toOlderWidget($widget);
        }
        return $config;
    }

    private static function toOlderWidget($widget) {
        // subtitles the older type doesn't have: it would show their id
        if (in_array($widget['type'], self::$_deviceTypes) && in_array($widget['subtitle'] ?? '', array(
            'measure', 'measures', 'climate', 'speed', 'mode', 'power', 'setpoint', 'level', 'energy',
            'moisture', 'volume', 'flow', 'battery', 'home', 'away', 'duration', 'goal', 'app', 'channel', 'area'
        ))) $widget['subtitle'] = '';
        switch ($widget['type']) {
            case 'lock':
                $widget['type'] = 'generic-switch';
                $widget['onAction'] = $widget['lockAction'] ?? null;
                $widget['offAction'] = $widget['unlockAction'] ?? null;
                $widget['text0'] = 'Déverrouillée';
                $widget['text1'] = 'Verrouillée';
                if (($widget['subtitle'] ?? '') == 'user') $widget['subtitle'] = '';
                break;
            case 'siren':
                $widget['type'] = 'generic-switch';
                $widget['text0'] = 'Prête';
                $widget['text1'] = 'En marche';
                break;
            case 'weather':
                $widget['type'] = 'temperature';
                $widget['statusInfo'] = $widget['tempInfo'] ?? null;
                if (($widget['subtitle'] ?? '') == 'conditions') $widget['subtitle'] = '';
                break;
            case 'energy':
                // the consumption when it is measured, else the grid
                $widget['type'] = 'power';
                $widget['statusInfo'] = !empty($widget['homeInfo']['id']) ? $widget['homeInfo'] : ($widget['gridInfo'] ?? null);
                if (in_array($widget['subtitle'] ?? '', array('exchange', 'dayProduction', 'dayAutonomy', 'daySelfUse'))) $widget['subtitle'] = '';
                break;
            case 'tempo':
                $widget['type'] = 'generic-info-string';
                $widget['statusInfo'] = $widget['todayInfo'] ?? null;
                if (in_array($widget['subtitle'] ?? '', array('period', 'tomorrow', 'daysLeft'))) $widget['subtitle'] = '';
                break;
            case 'air-quality':
                // the measure it has, CO2 first
                $widget['type'] = 'generic-info-numeric';
                foreach (array('co2Info', 'aqiInfo', 'pm25Info', 'pm10Info', 'vocInfo', 'coInfo') as $key) {
                    if (empty($widget[$key]['id'])) continue;
                    if (($widget[$key]['subType'] ?? '') == 'string') $widget['type'] = 'generic-info-string';
                    $widget['statusInfo'] = $widget[$key];
                    break;
                }
                break;
            case 'fan':
            case 'water-heater':
            case 'humidifier':
            case 'valve':
            case 'tv-remote':
                // a switch when it has a state and both commands, else its value or state
                $valve = $widget['type'] == 'valve';
                $on = $widget[$valve ? 'openAction' : 'onAction'] ?? ($widget['toggleAction'] ?? null);
                $off = $widget[$valve ? 'closeAction' : 'offAction'] ?? ($widget['toggleAction'] ?? null);
                if (!empty($widget['statusInfo']['id']) && !empty($on['id']) && !empty($off['id'])) {
                    $widget['type'] = 'generic-switch';
                    $widget['onAction'] = $on;
                    $widget['offAction'] = $off;
                    $widget['text0'] = $valve ? 'Fermée' : 'Arrêté';
                    $widget['text1'] = $valve ? 'Ouverte' : 'En marche';
                } else {
                    $widget['statusInfo'] = $widget['tempInfo'] ?? ($widget['humidityInfo'] ?? ($widget['statusInfo'] ?? null));
                    $widget['type'] = 'generic-info-string';
                }
                break;
            case 'robot':
                // its state: the older types have no word for "paused" or "returning"
                $widget['type'] = 'generic-info-string';
                foreach (array('statusInfo', 'batteryInfo', 'dockInfo') as $key) {
                    if (empty($widget[$key]['id'])) continue;
                    $widget['statusInfo'] = $widget[$key];
                    break;
                }
                break;
            case 'presence':
                // the first person only: older types show one command
                $person = $widget['persons'][0] ?? null;
                $widget['type'] = 'generic-info-string';
                $widget['statusInfo'] = is_array($person) ? array('id' => $person['id'], 'type' => 'info', 'subType' => 'string') : null;
                break;
            case 'calendar':
                // the events in progress of the first calendar
                $calendar = $widget['calendars'][0] ?? null;
                $widget['type'] = 'generic-info-string';
                $widget['statusInfo'] = is_array($calendar) ? array('id' => $calendar['id'], 'type' => 'info', 'subType' => 'string') : null;
                if (($widget['subtitle'] ?? '') == 'inProgress') $widget['subtitle'] = '';
                break;
            case 'timer':
                $widget['type'] = 'generic-info-string';
                $widget['statusInfo'] = $widget['remainingInfo'] ?? null;
                break;
            case 'counter':
                $widget['type'] = 'generic-info-numeric';
                break;
            case 'garage':
                $widget['type'] = 'frontgate';
                $toggle = $widget['toggleAction'] ?? null;
                $widget['openAction'] = $widget['openAction'] ?? $toggle;
                $widget['closeAction'] = $widget['closeAction'] ?? $toggle;
                break;
        }
        return $widget;
    }

    public static function getRangeStatus($cmdData, $action, &$device) {
        $device['rangeStatus'] = $cmdData[$action['id']];
        if (isset($action['minValue'])) {
            $device['minValue'] = floatval($action['minValue']);
        }
        if (isset($action['maxValue'])) {
            $device['maxValue'] = floatval($action['maxValue']);
        }
        if (isset($action['step'])) {
            $device['stepValue'] = floatval($action['step']);
        }
        if (isset($action['unit'])) {
            $device['rangeUnit'] = $action['unit'];
        }
    }

    public static function experimentalGetMode($modeName) {
        $modeName = strtolower($modeName);
        // JCLog::debug('experimentalGetMode - name = ' . $modeName);
        if (in_array($modeName, ["off", "eteindre", "éteindre"])) return 'off';
        if (strpos($modeName, "froid") !== false) return 'cold';
        if (strpos($modeName, "chaud") !== false) return 'heat';
        if (strpos($modeName, "auto") !== false) return 'heat_cool';
        if (strpos($modeName, "eco") !== false) return 'eco';

        return "";
    }

    public static function getModes($modes) {
        $res = array();
        foreach ($modes as $mode) {
            array_push($res, self::experimentalGetMode($mode['name']));
        }
        return array_unique($res);
    }

    public static function getHistoryValueInfo($cmdId) {

        $cmd = cmd::byId($cmdId);

        try {

            if (is_object($cmd) && $cmd->getIsHistorized() == 1 && $cmd->getSubType() != 'string') {
                $startHist = date('Y-m-d H:i:s', strtotime(date('Y-m-d H:i:s') . ' -' . config::byKey('historyCalculPeriod') . ' hour'));
                $historyStatistique = $cmd->getStatistique($startHist, date('Y-m-d H:i:s'));

                $val = $cmd->execCmd();
                if ($historyStatistique['avg'] == 0 && $historyStatistique['min'] == 0 && $historyStatistique['max'] == 0 && $val != '') {
                    $averageHistoryValue = round($val, 1);
                    $minHistoryValue = round($val, 1);
                    $maxHistoryValue = round($val, 1);
                } else {
                    $averageHistoryValue = round($historyStatistique['avg'], 1);
                    $minHistoryValue = round($historyStatistique['min'], 1);
                    $maxHistoryValue = round($historyStatistique['max'], 1);
                }

                $startTendance = date('Y-m-d H:i:s', strtotime(date('Y-m-d H:i:s') . ' -' . config::byKey('historyCalculTendance') . ' hour'));
                $tendanceData = $cmd->getTendance($startTendance, date('Y-m-d H:i:s'));
                if ($tendanceData > config::byKey('historyCalculTendanceThresholddMax')) {
                    $tendance = "up";
                } else if ($tendanceData < config::byKey('historyCalculTendanceThresholddMin')) {
                    $tendance = "down";
                } else {
                    $tendance = "stable";
                }
            }
        } catch (TypeError $e) {
            JCLog::warning('history error with cmdId ' . $cmdId . ' / val=' . ($val ?? null));
            JCLog::debug('Error :' . $e->getMessage());
        } catch (Exception $e) {
            JCLog::error('exception history cmdId ' . $cmdId . ' -> ' . $e->getMessage());
        }

        return array(
            'averageValue' => $averageHistoryValue ?? 0,
            'minValue' => $minHistoryValue ?? 0,
            'maxValue' => $maxHistoryValue ?? 0,
            'tendance' => $tendance ?? null,
        );
    }

    public static function hasObjectId($obj, $id) {

        foreach ($obj as $item) {
            // JCLog::debug('check id [' . $id . '] in item ' . json_encode($item));
            if ($item['id'] == $id) return true;
        }

        return false;
    }


    /**
     * Do the copy of the appPref backup file from one equipment to one or several other. Only the gridLayout part is copied
     *
     * @param string $eqFrom apiKey from the JC equipment source
     * @param string $eqToList one or several apiKey (separated with a coma) of the target JC equipments
     * @return bool true if success, otherwise false
     */
    public static function copyGridLayout($eqFrom, $eqToList) {
        $allGood = true;
        $eqTemp = JeedomConnect::byLogicalId($eqFrom, 'JeedomConnect');
        if (!is_object($eqTemp)) {
            JCLog::warning('Origne Id [' . $eqFrom . '] does not match any of the current JC equipment');
            return false;
        }

        $dir = JeedomConnect::$_backup_dir . '/' . $eqFrom;
        $lastAppPref = self::getLastFile($dir, 'appPref*');

        $file = $dir . '/' . $lastAppPref;

        if ($lastAppPref == null || !file_exists($file)) {
            JCLog::info('No backup found, sorry ... ');
            return false;
        }

        $fileContent = json_decode(file_get_contents($file), true);
        if (!key_exists('gridLayout', $fileContent)) {
            JCLog::info('Sorry no "gridLayout" property found in the backup File ');
            return false;
        }

        // JCLog::debug('"gridLayout" property =>' . json_encode($fileContent['gridLayout']));

        $eqToList = explode(",", $eqToList);

        foreach ($eqToList as $eq) {
            JCLog::debug('Trying to copy gridLayout backup from ' . $eqFrom . ' to ' . $eq);
            $eqTemp = JeedomConnect::byLogicalId($eq, 'JeedomConnect');
            if (!is_object($eqTemp)) {
                JCLog::warning('Final Id [' . $eq . '] does not match any of the current JC equipment');
                continue;
            }

            $fileCopy = JeedomConnect::$_backup_dir .  $eq . '/appPref-GridLayout-' . date('d-m-y') . '-' . time() . '.json';
            JCLog::debug('Filename destination : ' . $fileCopy);
            $copy = file_put_contents($fileCopy, json_encode(array('gridLayout' => $fileContent['gridLayout']), JSON_PRETTY_PRINT));

            if (!$copy) {
                $allGood = false;
                JCLog::warning('Copy to [' . $eq . '] goes wrong');
            } else {
                JCLog::info('Copy to [' . $eq . '] - SUCCESS');
            }
        }

        return $allGood;
    }


    public static function getLastFile($dir, $pattern = null) {

        $latest_ctime = 0;
        $latest_filename = null;

        $d = dir($dir);
        while (false !== ($entry = $d->read())) {
            if ($pattern != null && !fnmatch($pattern, $entry)) continue;

            $filepath = "{$dir}/{$entry}";
            if (is_file($filepath) && filectime($filepath) > $latest_ctime) {
                $latest_ctime = filectime($filepath);
                $latest_filename = $entry;
            }
        }

        return $latest_filename;
    }


    /**
     * Copy the configuration file from equipement $from to one or several equipement $toArray
     * If $withCustom apply, then also the customsation of the equipment will be copy
     *
     * @param string $from
     * @param array $toArray
     * @param boolean $withCustom
     * @return void
     */
    public static function copyConfig($from, $toArray  = array(), $withCustom = false, $throwException = true) {

        // $from / $toArray: config keys (<apiKey> = default session, <apiKey>-<sessionId>)
        $copy = true;
        if ($withCustom) {
            $copy = JeedomConnectWidget::copyCustomData($from, $toArray, false, true);
        }

        $copy = JeedomConnect::copyConfig($from, $toArray) && $copy;

        if (!$copy && $throwException) {
            throw new Exception("Issue while copying the config");
        }
        return;
    }

    public static function installAndMigration() {

        if (config::byKey('userImgPath',   'JeedomConnect') == '') {
            config::save('userImgPath', 'plugins/JeedomConnect/data/img/user_files/', 'JeedomConnect');
        } else {
            $userImgPath = ltrim(config::byKey('userImgPath',   'JeedomConnect'), "/");
            if (substr($userImgPath, -1) != "/") {
                $userImgPath .= "/";
            }
            config::save('userImgPath', $userImgPath, 'JeedomConnect');
        }

        $realPath = __DIR__ . '/../../../../' . config::byKey('userImgPath',   'JeedomConnect');
        if (!is_dir($realPath)) {
            if (!mkdir($realPath))  JCLog::error("mkdir FAILED for " . $realPath);
        }

        if (config::byKey('migration::imgCond',   'JeedomConnect') == '') {
            JeedomConnect::migrateCondImg();
        }

        if (config::byKey('migration::customData',   'JeedomConnect') == '') {
            JeedomConnect::migrateCustomData();
        }

        if (config::byKey('migration::notifAll',   'JeedomConnect') == '') {
            JeedomConnect::migrationAllNotif();
        }

        if (config::byKey('migration::notifAll2',   'JeedomConnect') == '') {
            JeedomConnect::migrationAllNotif2();
        }

        if (config::byKey('migration::appPref',   'JeedomConnect') == '') {
            JeedomConnect::migrateAppPref();
        }

        if (config::byKey('fix::notifID',   'JeedomConnect') == '') {
            JeedomConnect::fixNotif();
        }
        if (config::byKey('fix::notifCmdDummy',   'JeedomConnect') == '') {
            JeedomConnect::fixNotifCmdDummy();
        }
        if (config::byKey('migration::widgetsConfig',   'JeedomConnect') == '') {
            JeedomConnectWidget::migrateWidgetsConfig();
        }

        $pluginInfo = JeedomConnect::getPluginInfo();
        config::save('version', $pluginInfo['version'] ?? '#NA#', 'JeedomConnect');
    }
}
