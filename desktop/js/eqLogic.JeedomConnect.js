var originalPwd = null;
$("#actionPwd").focusin(function () {
    if (originalPwd === null) {
        originalPwd = $(this).val();
    }
});


function saveEqLogic(_eqLogic) {
    if (!isset(_eqLogic.configuration)) {
        _eqLogic.configuration = {};
    }

    currentPwd = $("#actionPwd").val();
    if (originalPwd !== null && originalPwd != currentPwd) {
        _eqLogic.configuration.pwdChanged = 'true';
    }

    return _eqLogic;
}


$('.eqLogicAttr.checkJcConnexionOption').on('change', function () {

    var useWs = $('.eqLogicAttr[data-l1key=configuration][data-l2key=useWs]');
    var polling = $('.eqLogicAttr[data-l1key=configuration][data-l2key=polling]');
    disableCheckboxWsPolling(useWs, polling);


});


$('.eqLogicAttr[data-l1key=configuration][data-l2key=apiKey]').on('change', function () {
    var key = $('.eqLogicAttr[data-l1key=configuration][data-l2key=apiKey]').text();
    $('#img_config').attr("src", 'plugins/JeedomConnect/data/qrcodes/' + key + '.png?' + new Date().getTime());

});

//*****
//----  SESSIONS (multi-session): layouts of this equipment, the app shows one of them

var jcSessions = { active: '', sessions: [] };

function jcEscape(text) {
    return String(text == null ? '' : text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function jcSelectedSession() {
    return $('#jcSession-select').val() || '';
}

function jcSessionById(id) {
    return jcSessions.sessions.find(s => s.id === id);
}

// config key of the chosen session: <apiKey> (default session) or <apiKey>-<sessionId>
function jcSelectedConfigKey() {
    const session = jcSessionById(jcSelectedSession());
    return session ? session.configKey : $('.eqLogicAttr[data-l1key=configuration][data-l2key=apiKey]').value();
}

function jcSelectedSessionLabel() {
    const session = jcSessionById(jcSelectedSession());
    return (jcSessions.sessions.length > 1 && session) ? ' (session ' + session.name + ')' : '';
}

function jcSessionsAjax(data, success) {
    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: Object.assign({ eqId: $('.eqLogicAttr[data-l1key=id]').value() }, data),
        dataType: 'json',
        success: function (res) {
            if (res.state != 'ok') {
                $('#div_alert').showAlert({ message: res.result, level: 'danger' });
                return;
            }
            jcSessions = res.result;
            jcRenderSessions(data.selected);
            if (success) success(res.result);
        }
    });
}

function jcRenderSessions(selected) {
    const current = (selected !== undefined) ? selected : jcSelectedSession();
    const select = $('#jcSession-select').empty();
    // name + number of widgets (label), name alone with an older answer
    jcSessions.sessions.forEach(s => select.append($('<option>').val(s.id).text(s.label || s.name)));
    select.val(jcSessionById(current) ? current : '');
    jcRefreshSessionButtons();
}

function jcRefreshSessionButtons() {
    $('#jcSession-remove').toggle(jcSelectedSession() !== '');
    $('#jcSession-show').toggle(jcSessions.sessions.length > 1 && jcSelectedSession() !== jcSessions.active);
    const active = jcSessionById(jcSessions.active);
    $('#jcSession-active').text((jcSessions.sessions.length > 1 && active) ? "Affichée dans l'application : " + active.name : '');
}

function jcLoadSessions(selected) {
    jcSessionsAjax({ action: 'getSessions', selected: selected });
}

$('#jcSession-select').on('change', jcRefreshSessionButtons);

$('#jcSession-add').on('click', function () {
    getSimpleModal({
        title: "Ajouter une session",
        fields: [
            { type: "name" },
            {
                title: "Contenu", type: "radios", choices: [{ id: 'jcNew_empty', name: 'Vide', selected: 'checked' }].concat(
                    jcSessions.sessions.map(s => ({ id: 'jcNew_' + s.id, name: 'Copie de ' + jcEscape(s.name) })))
            },
            { type: 'description', text: "La copie reprend les menus, les widgets et leurs personnalisations." }
        ]
    }, function (result) {
        const copy = result.radio && result.radio !== 'jcNew_empty';
        jcSessionsAjax({
            action: 'addSession', name: result.name, copy: copy ? 1 : 0,
            from: copy ? result.radio.substring('jcNew_'.length) : ''
        }, function (res) {
            jcRenderSessions(res.added.id);
            $('#div_alert').showAlert({ message: "Session ajoutée", level: 'success' });
        });
    });
});

$('#jcSession-rename').on('click', function () {
    const session = jcSessionById(jcSelectedSession());
    if (!session) return;
    getSimpleModal({
        title: "Renommer la session",
        fields: [{ type: "name", value: jcEscape(session.name) }]
    }, function (result) {
        jcSessionsAjax({ action: 'renameSession', sessionId: session.id, name: result.name, selected: session.id });
    });
});

$('#jcSession-remove').on('click', function () {
    const session = jcSessionById(jcSelectedSession());
    if (!session || session.id === '') return;
    getSimpleModal({
        title: "Confirmation",
        fields: [{
            type: "string",
            value: "Supprimer la session <b>" + jcEscape(session.name) + "</b> (menus, widgets ajoutés et personnalisations) ?" +
                (session.id === jcSessions.active ? "<br><br>Elle est affichée dans l'application, qui passera sur la session principale." : '')
        }]
    }, function () {
        jcSessionsAjax({ action: 'removeSession', sessionId: session.id, selected: '' });
    });
});

// the phone switches at its next exchange with Jeedom (at once while the app is open)
$('#jcSession-show').on('click', function () {
    const session = jcSessionById(jcSelectedSession());
    if (!session) return;
    jcSessionsAjax({ action: 'showSession', sessionId: session.id, selected: session.id }, function () {
        $('#div_alert').showAlert({
            message: "Session " + jcEscape(session.name) + " affichée dans l'application (dès que l'application est ouverte)",
            level: 'success'
        });
    });
});

$("#assistant-btn").click(function () {
    openAssistantWidgetModal($('.eqLogicAttr[data-l1key=id]').value(), undefined, jcSelectedSession());

});

$("#notifConfig-btn").click(function () {
    openAssistantNotificationModal($('.eqLogicAttr[data-l1key=id]').value());
});

$('.jeedomConnect').off('click', '#export-btn').on('click', '#export-btn', function () {

    // config key of the chosen session
    var apiKeyVal = jcSelectedConfigKey();

    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: {
            action: 'generateFile',
            type: 'exportEqConf',
            apiKey: apiKeyVal
        },
        dataType: 'json',
        success: function (data) {
            if (data.state != 'ok') {
                $('#div_alert').showAlert({
                    message: data.result,
                    level: 'danger'
                });
            }
            else {
                download(apiKeyVal + '.json', JSON.stringify(data.result), true);
            }
        }
    });

})


$('.jeedomConnect').off('click', '#exportAll-btn').on('click', '#exportAll-btn', function () {
    var apiKey = jcSelectedConfigKey();

    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: {
            'action': 'getConfig',
            'apiKey': apiKey,
            all: true
        },
        dataType: 'json',
        success: function (data) {
            //console.log("roomList ajax received : ", data) ;
            if (data.state != 'ok') {
                $('#div_alert').showAlert({
                    message: data.result,
                    level: 'danger'
                });
            }
            else {
                download(apiKey + '_DEBUG.json', JSON.stringify(data.result), true);
            }
        }
    });


});

$('.jeedomConnect').off('click', '#copy-btn').on('click', '#copy-btn', function () {
    // source: the chosen session, copied into the session of the same name of each target equipment
    var from = jcSelectedConfigKey();
    var fromSession = jcSessionById(jcSelectedSession());
    var fromLabel = fromSession ? fromSession.name : '';

    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: { 'action': 'getEquipments' },
        dataType: 'json',
        success: function (data) {
            if (data.state != 'ok') {
                $('#div_alert').showAlert({ message: data.result, level: 'danger' });
                return;
            }
            allJCEquipments = data.result;
            jcCopyConfigModal(from, fromLabel);
        }
    });
});

function jcCopyConfigModal(from, fromLabel) {
    var currentEqId = $('.eqLogicAttr[data-l1key=id]').value();
    var otherEquipments = allJCEquipments.filter(eq => String(eq.eqId) !== String(currentEqId)).map(eq => ({
        id: eq.eqId,
        name: jcEscape(eq.name)
    }));
    getSimpleModal({
        title: "Copier la session " + fromLabel + " vers quel(s) appareil(s)",
        fields: [
            { title: "Choix", type: "checkboxes", choices: otherEquipments },
            { type: "line" },
            { title: "Inclure les perso", type: "radios", choices: [{ id: 'yes', name: 'Oui', selected: 'checked' }, { id: 'no', name: 'Non' },] },
            {
                type: 'description', text: "La session « " + jcEscape(fromLabel) + " » est copiée sur chaque appareil choisi, dans sa session du même nom" +
                    " (qui est remplacée, une confirmation est demandée), sinon dans une nouvelle session. Pour la dupliquer sur cet appareil, utilisez + à côté des sessions."
            }
        ]
    }, function (result) {
        if (result.checkboxes.length === 0) {
            throw "Il faut sélectionner au moins un appareil ! ";
        }
        jcCopySession(from, result.checkboxes, result.radio == 'yes', false);
    });
}

function jcCopySession(from, to, withCustom, confirmed) {
    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: {
            'action': 'copySession',
            'from': from,
            'to': to,
            'withCustom': withCustom ? 1 : 0,
            'confirmed': confirmed ? 1 : 0
        },
        dataType: 'json',
        success: function (data) {
            if (data.state != 'ok') {
                $('#div_alert').showAlert({ message: data.result, level: 'danger' });
                return;
            }
            if (data.result.conflicts) {
                getSimpleModal({
                    title: "Confirmation",
                    fields: [{
                        type: "string",
                        value: "Ces sessions portent déjà ce nom, leur configuration sera remplacée :<br><b>" +
                            data.result.conflicts.map(jcEscape).join('<br>') + "</b><br><br>Continuer ?"
                    }]
                }, function () {
                    jcCopySession(from, to, withCustom, true);
                });
                return;
            }
            $('#div_alert').showAlert({ message: "Copiée vers : " + data.result.copied.map(jcEscape).join(', '), level: 'success' });
        }
    });
}

$("#import-btn").click(function () {
    $("#import-input").click();
});

// multi-session: asks the session to import into (an existing one or a new one), then
// calls back with its config key
function jcChooseImportSession(callback) {
    getSimpleModal({
        title: "Importer dans quelle session ?",
        fields: [
            {
                title: "Session", type: "radios", choices: jcSessions.sessions.map(s => ({
                    id: 'jcImp_' + s.id, name: jcEscape(s.name), selected: s.id === jcSelectedSession() ? 'checked' : ''
                })).concat([{ id: 'jcImp_new', name: 'Nouvelle session' }])
            },
            { type: "name", required: false },
            { type: 'description', text: "Le nom ne sert que pour une nouvelle session. La configuration actuelle de la session choisie sera remplacée." }
        ]
    }, function (result) {
        if (!result.radio) throw "Il faut choisir une session !";
        if (result.radio === 'jcImp_new') {
            if (!result.name) throw "Le nom de la nouvelle session est obligatoire";
            jcSessionsAjax({ action: 'addSession', name: result.name, copy: 0 }, function (res) {
                jcRenderSessions(res.added.id);
                callback(res.added.configKey);
            });
            return;
        }
        const session = jcSessionById(result.radio.substring('jcImp_'.length));
        $('#jcSession-select').val(session.id);
        jcRefreshSessionButtons();
        callback(session.configKey);
    });
}

$("#import-input").change(function () {
    if ($(this).prop('files').length > 0) {
        file = $(this).prop('files')[0];
        var reader = new FileReader();
        reader.onload = (function (theFile) {
            return function (e) {
                config = e.target.result;
                jcChooseImportSession(function (key) {
                $.post({
                    url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
                    data: {
                        action: 'uploadWidgets',
                        import: 'eqConfig',
                        data: config,
                        apiKey: key
                    },
                    dataType: 'json',
                    error: function (error) {
                        $('#div_alert').showAlert({ message: data.result, level: 'danger' });
                    },
                    success: function (data) {
                        var levelType = (data.state != 'ok') ? 'danger' : 'success';
                        $('#div_alert').showAlert({ message: data.result, level: levelType });

                    },

                });
                });
            };
        })(file);
        reader.readAsText(file);
        $(this).prop("value", "");
    }
});


$(".btRegenerateApiKey").click(function () {
    var warning = "<i source='md' name='alert-outline' style='color:#ff0000' class='mdi mdi-alert-outline'></i>";

    getSimpleModal({
        title: "Confirmation",
        fields: [
            {
                type: "string",
                value: "Avant de réaliser cette opération, assurez-vous que l'application n'est pas lancée sur votre appareil.<br><br>Voulez-vous vraiment regénérer la clé API de cet équipement ?"
            }]
    }, function (result) {
        $.post({
            url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
            data: {
                'action': 'regenerateApiKey',
                'eqId': $('.eqLogicAttr[data-l1key=id]').value(),
                'apiKey': $('.eqLogicAttr[data-l1key=configuration][data-l2key=apiKey]').value()
            },
            cache: false,
            dataType: 'json',
            async: false,
            success: function (data) {
                if (data.state != 'ok') {
                    $('#div_alert').showAlert({
                        message: data.result,
                        level: 'danger'
                    });
                }
                else {
                    // console.log('btRegenerateApiKey data :', data);
                    var ApiKey = data.result.newapikey;
                    // console.log('new api key', ApiKey);
                    $('.eqLogicAttr[data-l1key=configuration][data-l2key=apiKey]').text(ApiKey)
                    $('#img_config').attr("src", 'plugins/JeedomConnect/data/qrcodes/' + ApiKey + '.png?' + new Date().getTime());
                }
            },
            error: function (error) {
                console.log("error while regenerating the api key", error)
            }
        });
    });
})

$("#qrcode-regenerate").click(function () {
    var key = $('.eqLogicAttr[data-l1key=configuration][data-l2key=apiKey]').text();
    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: {
            'action': 'generateQRcode',
            'id': $('.eqLogicAttr[data-l1key=id]').value()
        },
        success: function () {
            $('#img_config').attr("src", 'plugins/JeedomConnect/data/qrcodes/' + key + '.png?' + new Date().getTime());
        },
        error: function (error) {
            console.log("error while generating qr code ", error)
        }
    });
});

$("#removeDevice").click(function () {
    $.post({
        url: "plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php",
        data: {
            'action': 'removeDevice',
            'id': $('.eqLogicAttr[data-l1key=id]').value()
        },
        success: function () {
            $('.eqLogicAttr[data-l1key=configuration][data-l2key=deviceName]').html('');
        },
        error: function (error) {
            console.log("error to remove device ", error);
        }
    });
});


$('.eqLogicAttr[data-l1key=name]').change(function () {
    $('.eqNameQrCode').text($('.eqLogicAttr[data-l1key=name]').val());
})

$("body").on('click', '.imagePicker', function () {
    var newElt = $(this).nextAll("a[data-id^='icon-']:first");

    getIconModal({ title: "Choisir une icône ou une image", withIcon: "0", withImg: "1", icon: htmlToIcon(newElt.children().first()), elt: newElt }, (result, _params) => {

        $(_params.elt).html(iconToHtml(result));
        var imgPath = $(_params.elt).find('img').attr('src');
        $(this).nextAll(".eqLogicAttr[data-l1key=configuration][data-l2key=customImg]:first").value(imgPath);
    });
});

$("body").on('change', '.eqLogicAttr[data-l1key=configuration][data-l2key=customImg]', function () {
    if ($(this).val != '') {
        $(this).siblings('a[data-id=icon-div]').find('img').attr('src', $(this).val());
    }
})

$("body").on('click', '.removeImage', function () {
    $(this).empty();
    $('.removeImage').val('');
});



$('.showGeofence').off('click').on('click', function () {
    $("#mapsModal").dialog('destroy').remove();
    $('body').append('<div id="mapsModal"></div>');
    var coeff = ($(window).width() < 1920) ? 0.9 : 0.8;
    $('#mapsModal').dialog({
        title: "{{Geofencing}}",
        width: coeff * $(window).width(),
        height: 640,
        modal: true,
        closeText: '',
        close: function () {
            var vars = getUrlVars()
            var url = 'index.php?'

            url = getCustomParamUrl(url, vars);

            jeedomUtils.loadPage(url)
        }
    });
    $('#mapsModal').load('index.php?v=d&plugin=JeedomConnect&modal=position.JeedomConnect&geo=true&eqId=' + $('.eqLogicAttr[data-l1key=id]').value()).dialog('open');
})


//*****
//----  GET CHANGES DONE BY THE USER TO REGEN THE QRCODE

function printEqLogic(_eqLogic) {
    jcLoadSessions('');
    $('.qrCodeImg').show();
    $('.infoRefresh').hide();
    $('.eqLogicAttr[data-l2key=qrRefresh]').prop('checked', false);
}

$('.needJCRefresh').on('change', function () {
    $('.qrCodeImg').hide();
    $('.infoRefresh').show();
    $('.eqLogicAttr[data-l2key=qrRefresh]').prop('checked', true);
})
