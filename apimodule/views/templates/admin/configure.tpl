{*
* 2007-2020 PrestaShop
*
* NOTICE OF LICENSE
*
* This source file is subject to the Academic Free License (AFL 3.0)
* that is bundled with this package in the file LICENSE.txt.
* It is also available through the world-wide-web at this URL:
* http://opensource.org/licenses/afl-3.0.php
* If you did not receive a copy of the license and are unable to
* obtain it through the world-wide-web, please send an email
* to license@prestashop.com so we can send you a copy immediately.
*
* DISCLAIMER
*
* Do not edit or add to this file if you wish to upgrade PrestaShop to newer
* versions in the future. If you wish to customize PrestaShop for your
* needs please refer to http://www.prestashop.com for more information.
*
*  @author    PrestaShop SA <contact@prestashop.com>
*  @copyright 2007-2020 PrestaShop SA
*  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}

{if $error_warning}
    <div class="alert alert-warning">
        <button type="button" class="close" data-dismiss="alert">×</button>
        {$error_warning}
    </div>
{/if}
<div class="alert alert-success user_devices_deleted d_none">
    <button type="button" class="close">×</button>
    {l s='User devices has been deleted.' mod='apimodule'}
</div>
<div class="alert alert-warning user_devicec_not_deleted d_none">
    <button type="button" class="close">×</button>
    {l s='User devices hasn\'t been deleted.' mod='apimodule'}
</div>
<div class="alert alert-success device_deleted d_none">
    <button type="button" class="close">×</button>
    {l s='Device has been deleted.' mod='apimodule'}
</div>
<div class="alert alert-warning device_not_deleted d_none">
    <button type="button" class="close">×</button>
    {l s='Device hasn\'t been deleted.' mod='apimodule'}
</div>

<div class="text-center">
    <h1>
        {l s='Devices' mod='apimodule'}
    </h1>
</div>

<input type="hidden" id="site_id" value="{$site_id|escape:'htmlall':'UTF-8'}">
<input type="hidden" id="device_csrf" value="{$device_csrf|escape:'htmlall':'UTF-8'}">
<table class="table usersWithDevices">
    <thead>
    <tr class="column-headers">
        <th class="text-center">
            {l s='Os' mod='apimodule'}
        </th>
        <th class="text-center">
            {l s='Device model' mod='apimodule'}
        </th>
        <th class="text-center">
            {l s='Created at' mod='apimodule'}
        </th>
        <th class="text-center">
            {l s='Delete' mod='apimodule'}
        </th>
    </tr>
    </thead>
    <tbody>
        {if $devices}
            {foreach from=$devices item=device}
                <tr>
                    <td class="text-center">
                        {$device.device_platform}
                    </td>
                    <td class="text-center">
                        {$device.device_model}
                    </td>
                    <td class="text-center">
                        {$device.created_at}
                    </td>
                    <td class="text-center">
                        <span class="delete_device text-center" data-device_id="{$device.device_id}">
                            <i class="material-icons action-disabled">
                                clear
                            </i>
                        </span>
                    </td>
                </tr>
            {/foreach}
        {/if}
    </tbody>
</table>
<div class="panel qr">
    <div class="panel-heading">
        {l s='Get the Prestashop Mobile Admin PRO from Google Play' mod='apimodule'}
    </div>
    <div class="form-wrapper">
        <div class="form-group">
            <label class="control-label col-lg-3">
                {l s='QR-code for Prestashop Mobile Admin PRO' mod='apimodule'}
            </label>
            <div>
                <div>
                    <img src="{$pathModule}apimodule/views/img/android_qr.png" alt="" style="height: 187px; padding-left: 7px">
                </div>
                <p class="help-block">
                    {l s='Use your device camera to read the QR-code' mod='apimodule'}
                </p>
            </div>
        </div>
    </div>
</div>

<div class="panel qr">
    <div class="panel-heading">
        {l s='Get the Prestashop Mobile Admin PRO from App Store' mod='apimodule'}
    </div>
    <div class="form-wrapper">
        <div class="form-group">
            <label class="control-label col-lg-3">
                {l s='QR-code for Prestashop Mobile Admin PRO' mod='apimodule'}
            </label>
            <div>
                <div>
                    <img src="{$pathModule}apimodule/views/img/ios_qr.png" alt="" style="height: 187px; padding-left: 7px">
                </div>
                <p class="help-block">
                    {l s='Use your device camera to read the QR-code' mod='apimodule'}
                </p>
            </div>
        </div>
    </div>
</div>
