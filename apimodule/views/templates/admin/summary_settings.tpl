{*
* AI daily summary settings (module 2.5.0). Posts back to the current configure URL.
*}
<div class="panel" id="apimodule-summary-settings">
    <div class="panel-heading"><i class="icon-bar-chart"></i> {l s='AI daily summary' mod='apimodule'}</div>
    {foreach from=$summary_messages item=m}
        <div class="alert alert-{$m.type|escape:'htmlall':'UTF-8'}">{$m.text|escape:'htmlall':'UTF-8'}</div>
    {/foreach}
    <form method="post" action="" class="form-horizontal" autocomplete="off">
        <input type="hidden" name="summary_csrf" value="{$summary_csrf|escape:'htmlall':'UTF-8'}">
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Enable daily summary' mod='apimodule'}</label>
            <div class="col-lg-9"><input type="checkbox" name="summary_status" value="1"{if $summary_v.summary_status == '1'} checked{/if}></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Summary language' mod='apimodule'}</label>
            <div class="col-lg-3">
                <select name="summary_lang" class="form-control">
                    {foreach from=['uk' => 'Українська', 'ru' => 'Русский', 'en' => 'English'] key=code item=label}
                        <option value="{$code}"{if $summary_v.summary_lang == $code} selected{/if}>{$label}</option>
                    {/foreach}
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Token lifetime (days)' mod='apimodule'}</label>
            <div class="col-lg-2"><input type="text" name="token_ttl_days" class="form-control" value="{$summary_v.token_ttl_days|escape:'htmlall':'UTF-8'}"></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Summary time (store time zone)' mod='apimodule'}</label>
            <div class="col-lg-2"><input type="text" name="summary_time" class="form-control" value="{$summary_v.summary_time|escape:'htmlall':'UTF-8'}" placeholder="08:00"></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Low stock threshold' mod='apimodule'}</label>
            <div class="col-lg-2"><input type="text" name="summary_low_stock" class="form-control" value="{$summary_v.summary_low_stock|escape:'htmlall':'UTF-8'}"></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Low stock list and push' mod='apimodule'}</label>
            <div class="col-lg-9"><input type="checkbox" name="lowstock_status" value="1"{if $summary_v.lowstock_status == '1'} checked{/if}>
                <p class="help-block">{l s='Push once when a product or combination drops to the threshold or below; the mobile app lists them.' mod='apimodule'}</p></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Low stock push threshold' mod='apimodule'}</label>
            <div class="col-lg-2"><input type="text" name="lowstock_threshold" class="form-control" value="{$summary_v.lowstock_threshold|escape:'htmlall':'UTF-8'}"></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Stuck order states (IDs)' mod='apimodule'}</label>
            <div class="col-lg-5">
                <input type="text" name="summary_stuck_states" class="form-control" value="{$summary_v.summary_stuck_states|escape:'htmlall':'UTF-8'}" placeholder="{$summary_default_stuck|escape:'htmlall':'UTF-8'}">
                <p class="help-block">{l s='Comma-separated order state IDs. Empty = default (awaiting payment, payment accepted, processing, backorder).' mod='apimodule'}</p>
            </div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Shops for the daily push' mod='apimodule'}</label>
            <div class="col-lg-5">
                {foreach from=$summary_shops item=shop}
                    <label class="checkbox-inline"><input type="checkbox" name="summary_shops[]" value="{$shop.id|intval}"{if $shop.checked} checked{/if}> {$shop.name|escape:'htmlall':'UTF-8'}</label>
                {/foreach}
            </div>
        </div>
        <hr>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='AI provider' mod='apimodule'}</label>
            <div class="col-lg-3">
                <select name="ai_provider" class="form-control">
                    <option value=""{if $summary_v.ai_provider == ''} selected{/if}>{l s='Off (template text)' mod='apimodule'}</option>
                    <option value="openai"{if $summary_v.ai_provider == 'openai'} selected{/if}>OpenAI</option>
                    <option value="custom"{if $summary_v.ai_provider == 'custom'} selected{/if}>{l s='OpenAI-compatible (custom URL)' mod='apimodule'}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='API base URL' mod='apimodule'}</label>
            <div class="col-lg-5">
                <input type="text" name="ai_base_url" class="form-control" value="{$summary_v.ai_base_url|escape:'htmlall':'UTF-8'}" placeholder="https://api.openai.com/v1">
                <p class="help-block">{l s='https only (plain http only for localhost).' mod='apimodule'}</p>
            </div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Model' mod='apimodule'}</label>
            <div class="col-lg-3"><input type="text" name="ai_model" class="form-control" value="{$summary_v.ai_model|escape:'htmlall':'UTF-8'}" placeholder="gpt-4o-mini"></div>
        </div>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='API key' mod='apimodule'}</label>
            <div class="col-lg-5">
                <input type="password" name="ai_key" class="form-control" value="" autocomplete="new-password" placeholder="{if $summary_ai_key_set}{l s='Key is set - leave blank to keep it' mod='apimodule'}{/if}">
                {if $summary_ai_key_set}<label class="checkbox-inline"><input type="checkbox" name="ai_key_clear" value="1"> {l s='Remove the stored key' mod='apimodule'}</label>{/if}
                <p class="help-block">{l s='Only totals, product names and counts are sent to the provider - never customers, e-mails, addresses or order IDs.' mod='apimodule'}</p>
            </div>
        </div>
        <hr>
        <div class="form-group">
            <label class="control-label col-lg-3">{l s='Cron URL (run every 15 minutes)' mod='apimodule'}</label>
            <div class="col-lg-9"><input type="text" class="form-control" readonly value="{$summary_cron_url|escape:'htmlall':'UTF-8'}" onclick="this.select()">
                <label class="checkbox-inline"><input type="checkbox" name="regen_cron" value="1"> {l s='Generate a new cron secret on save' mod='apimodule'}</label>
            </div>
        </div>
        <div class="panel-footer">
            <button type="submit" name="submitApimoduleSummary" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Save' mod='apimodule'}</button>
        </div>
    </form>
</div>
