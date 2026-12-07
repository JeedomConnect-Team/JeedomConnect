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

// Command replacement in every widget (desktop/modal/replaceCmds.JeedomConnect.php),
// done by JeedomConnectWidgetLink::replaceCmds. A preview of the current rows is
// required before replacing; any change to the rows asks for a new one.

function jcReplaceEscape(text) {
  return $('<div>').text(text == null ? '' : String(text)).html();
}

function jcReplaceCall(action, data, onSuccess) {
  $.ajax({
    type: 'POST',
    url: 'plugins/JeedomConnect/core/ajax/jeedomConnect.ajax.php',
    data: Object.assign({ action: action }, data),
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error, $('#jc-replace-alert'));
    },
    success: function (result) {
      if (result.state != 'ok') {
        $('#jc-replace-alert').showAlert({ message: result.result, level: 'danger' });
        return;
      }
      onSuccess(result.result);
    }
  });
}

function jcReplaceCmdHtml(cmd) {
  if (!cmd) return '<i class="description">{{Non définie}}</i>';
  var html = jcReplaceEscape(cmd.human);
  if (!cmd.exists) html += ' <span class="label label-danger">{{supprimée}}</span>';
  return html;
}

function jcReplaceInvalidate() {
  $('#jc-replace-apply').addClass('disabled');
  $('#jc-replace-result').empty();
  $('#jc-replace-table tbody tr').find('.jc-replace-status').empty();
}

// row = {source: cmd info|null, target: cmd info|null, widgets: count|null}
function jcReplaceAddRow(row) {
  var source = row.source || null;
  var target = row.target || null;
  if (source) {
    var existing = $('#jc-replace-table tbody tr').filter(function () { return $(this).attr('data-source') == source.id; });
    if (existing.length) {
      // already listed: only fill a missing target
      if (target && !existing.attr('data-target')) jcReplaceSetCmd(existing, 'target', target);
      return;
    }
  }
  var tr = $('<tr>' +
    '<td><span class="jc-replace-source"></span> <a class="btn btn-default btn-xs jc-replace-pick" data-side="source" title="{{Choisir la commande}}"><i class="fas fa-list-alt"></i></a></td>' +
    '<td class="jc-replace-count" style="text-align:center;"></td>' +
    '<td><span class="jc-replace-target"></span> <a class="btn btn-default btn-xs jc-replace-pick" data-side="target" title="{{Choisir la commande}}"><i class="fas fa-list-alt"></i></a>' +
    '<div class="jc-replace-status"></div></td>' +
    '<td style="text-align:right;"><a class="btn btn-danger btn-xs jc-replace-remove" title="{{Retirer}}"><i class="fas fa-minus-circle"></i></a></td>' +
    '</tr>');
  jcReplaceSetCmd(tr, 'source', source);
  jcReplaceSetCmd(tr, 'target', target);
  tr.find('.jc-replace-count').text(row.widgets == null ? '' : row.widgets);
  $('#jc-replace-table tbody').append(tr);
}

function jcReplaceSetCmd(tr, side, cmd) {
  if (cmd) {
    tr.attr('data-' + side, cmd.id);
  } else {
    tr.removeAttr('data-' + side);
  }
  tr.find('.jc-replace-' + side).html(jcReplaceCmdHtml(cmd));
  jcReplaceInvalidate();
}

// {source id: target id} of the complete rows
function jcReplaceMap() {
  var map = {};
  $('#jc-replace-table tbody tr').each(function () {
    var source = $(this).attr('data-source');
    var target = $(this).attr('data-target');
    if (source && target) map[source] = target;
  });
  return map;
}

$('#jc-replace').off('click', '.jc-replace-pick-eq').on('click', '.jc-replace-pick-eq', function () {
  var input = $($(this).attr('data-target'));
  jeedom.eqLogic.getSelectModal({}, function (result) {
    input.val(result.human).attr('data-id', result.id);
  });
});

$('#jc-replace').off('click', '.jc-replace-pick').on('click', '.jc-replace-pick', function () {
  var tr = $(this).closest('tr');
  var side = $(this).attr('data-side');
  jeedom.cmd.getSelectModal({}, function (result) {
    if (!result.cmd || !result.cmd.id) return;
    jcReplaceSetCmd(tr, side, { id: String(result.cmd.id), human: result.human, exists: true });
    if (side == 'source') tr.find('.jc-replace-count').text('');
  });
});

$('#jc-replace').off('click', '.jc-replace-remove').on('click', '.jc-replace-remove', function () {
  $(this).closest('tr').remove();
  jcReplaceInvalidate();
});

$('#jc-replace-add').off('click').on('click', function () {
  jcReplaceAddRow({});
});

$('#jc-replace-match').off('click').on('click', function () {
  var sourceId = $('#jc-replace-source-eq').attr('data-id');
  var targetId = $('#jc-replace-target-eq').attr('data-id');
  if (!sourceId || !targetId) {
    $('#jc-replace-alert').showAlert({ message: "{{Choisissez les deux équipements}}", level: 'warning' });
    return;
  }
  if (sourceId == targetId) {
    $('#jc-replace-alert').showAlert({ message: "{{Choisissez deux équipements différents}}", level: 'warning' });
    return;
  }
  jcReplaceCall('replaceCmdsMatch', { sourceId: sourceId, targetId: targetId }, function (rows) {
    if (rows.length == 0) {
      $('#jc-replace-alert').showAlert({ message: "{{Aucune commande de cet équipement n'est utilisée par un widget}}", level: 'info' });
      return;
    }
    rows.forEach(jcReplaceAddRow);
    var unmatched = rows.filter(function (row) { return !row.target; }).length;
    if (unmatched > 0) {
      $('#jc-replace-alert').showAlert({ message: unmatched + " {{commande(s) sans correspondance : choisissez-les ou retirez-les}}", level: 'warning' });
    }
  });
});

$('#jc-replace-missing').off('click').on('click', function () {
  jcReplaceCall('replaceCmdsMissing', {}, function (rows) {
    if (rows.length == 0) {
      $('#jc-replace-alert').showAlert({ message: "{{Aucun widget n'utilise de commande supprimée}}", level: 'success' });
      return;
    }
    rows.forEach(jcReplaceAddRow);
  });
});

$('#jc-replace-preview').off('click').on('click', function () {
  var map = jcReplaceMap();
  var incomplete = $('#jc-replace-table tbody tr').length - Object.keys(map).length;
  if (Object.keys(map).length == 0) {
    $('#jc-replace-alert').showAlert({ message: "{{Aucune ligne complète (commande actuelle et nouvelle commande)}}", level: 'warning' });
    return;
  }
  jcReplaceCall('replaceCmdsPreview', { replaces: JSON.stringify(map) }, function (rows) {
    var hasError = false;
    var widgets = {};
    rows.forEach(function (row) {
      var tr = $('#jc-replace-table tbody tr').filter(function () { return $(this).attr('data-source') == row.source.id; });
      var status = '';
      if (row.error) {
        hasError = true;
        status = '<span class="label label-danger">' + jcReplaceEscape(row.error) + '</span>';
      } else if (row.warning) {
        status = '<span class="label label-warning">' + jcReplaceEscape(row.warning) + '</span>';
      }
      tr.find('.jc-replace-status').html(status);
      tr.find('.jc-replace-count').text(row.widgets.length);
      row.widgets.forEach(function (widget) { widgets[widget.id] = widget; });
    });

    var list = Object.values(widgets);
    var html = '<div class="alert ' + (hasError ? 'alert-danger' : 'alert-warning') + '">';
    if (hasError) {
      html += "{{Corrigez les lignes en erreur avant de remplacer.}}";
    } else {
      html += list.length + " {{widget(s) seront modifiés}}";
      if (incomplete > 0) html += ' — ' + incomplete + " {{ligne(s) incomplète(s) ignorée(s)}}";
    }
    html += '</div>';
    if (list.length > 0) {
      html += '<ul>' + list.map(function (widget) {
        return '<li><a href="' + jcReplaceEscape(widget.link) + '" target="_blank">' + jcReplaceEscape(widget.name) + '</a> <span class="description">(' + jcReplaceEscape(widget.id) + ')</span></li>';
      }).join('') + '</ul>';
    }
    $('#jc-replace-result').html(html);
    $('#jc-replace-apply').toggleClass('disabled', hasError || list.length == 0).data('map', map);
  });
});

$('#jc-replace-apply').off('click').on('click', function () {
  if ($(this).hasClass('disabled')) return;
  var map = $(this).data('map');
  bootbox.confirm("{{Remplacer ces commandes dans les widgets listés ? Les appareils recevront la nouvelle configuration.}}", function (result) {
    if (!result) return;
    jcReplaceCall('replaceCmdsApply', { replaces: JSON.stringify(map) }, function (done) {
      $('#jc-replace-table tbody').empty();
      jcReplaceInvalidate();
      var message = done.widgets.length + " {{widget(s) modifié(s)}}";
      if (done.customData > 0) message += ', ' + done.customData + " {{personnalisation(s) d'équipement}}";
      $('#jc-replace-alert').showAlert({ message: message, level: 'success' });
      if (typeof refreshWidgetDetails === 'function') refreshWidgetDetails();
    });
  });
});
