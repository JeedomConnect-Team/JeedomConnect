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

if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
?>

<div id="jc-replace" style="padding:0 10px;">
  <div style="display:none;" id="jc-replace-alert"></div>
  <div class="alert alert-info" style="margin-top:5px;">
    {{Remplace des commandes dans tous les widgets Jeedom Connect, y compris leurs personnalisations faites dans l'application (infos supplémentaires, badges, couleurs). L'outil « Remplacer » de Jeedom ne modifie pas les widgets Jeedom Connect. Les appareils reçoivent ensuite la nouvelle configuration.}}
    <br>{{Pour annuler, faites le remplacement inverse.}}
  </div>

  <legend><i class="fas fa-magic"></i> {{Préremplir}}</legend>
  <div class="form-horizontal" style="margin-bottom:10px;">
    <div class="form-group">
      <label class="col-sm-3 control-label">{{Équipement remplacé}}</label>
      <div class="col-sm-7">
        <div class="input-group">
          <input id="jc-replace-source-eq" class="form-control roundedLeft" readonly placeholder="{{Choisir un équipement}}">
          <span class="input-group-btn">
            <a class="btn btn-default roundedRight jc-replace-pick-eq" data-target="#jc-replace-source-eq" title="{{Choisir un équipement}}"><i class="fas fa-list-alt"></i></a>
          </span>
        </div>
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-3 control-label">{{Nouvel équipement}}</label>
      <div class="col-sm-7">
        <div class="input-group">
          <input id="jc-replace-target-eq" class="form-control roundedLeft" readonly placeholder="{{Choisir un équipement}}">
          <span class="input-group-btn">
            <a class="btn btn-default roundedRight jc-replace-pick-eq" data-target="#jc-replace-target-eq" title="{{Choisir un équipement}}"><i class="fas fa-list-alt"></i></a>
          </span>
        </div>
      </div>
    </div>
    <div class="form-group">
      <div class="col-sm-offset-3 col-sm-9">
        <a id="jc-replace-match" class="btn btn-primary"><i class="fas fa-link"></i> {{Associer leurs commandes}}</a>
        <a id="jc-replace-missing" class="btn btn-warning"><i class="fas fa-unlink"></i> {{Commandes supprimées utilisées par les widgets}}</a>
      </div>
    </div>
    <div class="description col-sm-offset-3">
      {{L'association reprend les commandes de l'équipement remplacé utilisées par au moins un widget, et cherche dans le nouvel équipement la commande de même type ayant le même identifiant logique, sinon le même nom, sinon le même type générique. Vérifiez-la avant de remplacer.}}
    </div>
  </div>

  <legend><i class="fas fa-exchange-alt"></i> {{Remplacements}}</legend>
  <table class="table table-condensed" id="jc-replace-table">
    <thead>
      <tr>
        <th style="width:42%;">{{Commande actuelle}}</th>
        <th style="width:8%; text-align:center;">{{Widgets}}</th>
        <th style="width:42%;">{{Nouvelle commande}}</th>
        <th style="width:8%;"></th>
      </tr>
    </thead>
    <tbody></tbody>
  </table>
  <a id="jc-replace-add" class="btn btn-default btn-sm"><i class="fas fa-plus"></i> {{Ajouter une commande}}</a>

  <div style="margin-top:15px;">
    <a id="jc-replace-preview" class="btn btn-default"><i class="fas fa-search"></i> {{Aperçu}}</a>
    <a id="jc-replace-apply" class="btn btn-danger disabled"><i class="fas fa-check"></i> {{Remplacer}}</a>
    <span class="description" style="margin-left:10px;">{{L'aperçu liste les widgets modifiés ; il est nécessaire avant de remplacer.}}</span>
  </div>
  <div id="jc-replace-result" style="margin-top:10px;"></div>
</div>

<?php include_file('desktop', 'replaceCmds.JeedomConnect', 'js', 'JeedomConnect'); ?>
