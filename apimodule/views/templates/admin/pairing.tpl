{*
* Mobile app connection by QR (module 2.7.0). Posts back to the current configure URL.
*}
<div class="panel" id="apimodule-pairing">
    <div class="panel-heading"><i class="icon-qrcode"></i> {l s='Mobile app connection (QR)' mod='apimodule'}</div>
    {foreach from=$pairing_messages item=m}
        <div class="alert alert-{$m.type|escape:'htmlall':'UTF-8'}">{$m.text|escape:'htmlall':'UTF-8'}</div>
    {/foreach}
    <p>{l s='Create a connection, then scan the QR code with the mobile app. The app gets its own access key; your password is never typed into the app. The code works once and for 10 minutes.' mod='apimodule'}</p>
    <form method="post" action="" class="form-inline" autocomplete="off">
        <input type="hidden" name="pairing_csrf" value="{$pairing_csrf|escape:'htmlall':'UTF-8'}">
        <div class="form-group">
            <label for="apimodule-device-name">{l s='Device name (optional)' mod='apimodule'}</label>
            <input type="text" id="apimodule-device-name" name="pairing_device_name" class="form-control" maxlength="100">
        </div>
        <button type="submit" name="submitApimoduleCreatePairing" value="1" class="btn btn-primary"><i class="icon-qrcode"></i> {l s='Create connection' mod='apimodule'}</button>
    </form>
    {if $pairing_payload}
        <div id="apimodule-pair-result" style="margin-top:15px">
            <p><strong>{l s='Scan this QR code with the mobile app' mod='apimodule'}</strong></p>
            <div id="apimodule-pair-qr" style="margin-bottom:10px"></div>
            <p>{l s='Or paste this text into the app:' mod='apimodule'}</p>
            <textarea id="apimodule-pair-payload" class="form-control" rows="3" readonly onclick="this.select()">{$pairing_payload|escape:'htmlall':'UTF-8'}</textarea>
            <p class="help-block">{l s='Valid for 10 minutes, single use. Code:' mod='apimodule'} <code>{$pairing_code|escape:'htmlall':'UTF-8'}</code></p>
        </div>
    {/if}
    <h4 style="margin-top:20px">{l s='Mobile connections' mod='apimodule'}</h4>
    <table class="table">
        <thead><tr><th>{l s='Device' mod='apimodule'}</th><th>{l s='Employee' mod='apimodule'}</th><th>{l s='Created' mod='apimodule'}</th><th>{l s='Last used' mod='apimodule'}</th><th></th></tr></thead>
        <tbody>
        {foreach from=$pairing_connections item=c}
            <tr>
                <td>{$c.device_name|escape:'htmlall':'UTF-8'}</td>
                <td>{$c.firstname|escape:'htmlall':'UTF-8'} {$c.lastname|escape:'htmlall':'UTF-8'} ({$c.email|escape:'htmlall':'UTF-8'})</td>
                <td>{$c.created_at|escape:'htmlall':'UTF-8'}</td>
                <td>{$c.last_used|escape:'htmlall':'UTF-8'}</td>
                <td>
                    <form method="post" action="" onsubmit="return confirm('{l s='Revoke this device? Its next request will be refused.' mod='apimodule' js=1}');">
                        <input type="hidden" name="pairing_csrf" value="{$pairing_csrf|escape:'htmlall':'UTF-8'}">
                        <input type="hidden" name="connection_id" value="{$c.id|intval}">
                        <button type="submit" name="submitApimoduleRevokeConnection" value="1" class="btn btn-danger btn-sm">{l s='Revoke' mod='apimodule'}</button>
                    </form>
                </td>
            </tr>
        {foreachelse}
            <tr><td colspan="5">{l s='No paired devices.' mod='apimodule'}</td></tr>
        {/foreach}
        </tbody>
    </table>
</div>
