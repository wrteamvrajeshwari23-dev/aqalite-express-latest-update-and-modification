<template>
    <div>
        <!-- ============ Campaign list ============ -->
        <template v-if="!form">
            <div class="rw-stats">
                <div><span>{{ tr('spins_used_30d', 'Spins played (30 days)') }}</span><b>{{ stats.spins_used || 0 }}</b></div>
                <div><span>{{ tr('wallet_given_30d', 'Wallet given (30 days)') }}</span><b>{{ money(stats.spins_wallet) }}</b></div>
                <div><span>{{ tr('promo_codes_won_30d', 'Promo codes won (30 days)') }}</span><b>{{ stats.spins_promo || 0 }}</b></div>
            </div>
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h5 class="card-title mb-0">{{ tr('spin_wheel_campaigns', 'Spin the wheel campaigns') }}</h5>
                        <p class="rw-desc">{{ tr('spin_wheel_campaigns_desc', 'A game on the home screen of the apps and website: no order needed. One campaign is live per module; switching one on switches the others off.') }}</p>
                    </div>
                    <b-button class="d-inline-flex align-items-center justify-content-center gap-1" v-if="canEdit" variant="primary" size="sm" @click="$router.push(LIST + '/create')"><i class="bi bi-plus d-inline-flex align-items-center justify-content-center"></i>{{ tr('new_campaign', 'New campaign') }}</b-button>
                </div>
                <div class="card-body">
                    <div v-if="loading" class="text-center py-4"><b-spinner small /></div>
                    <p v-else-if="!campaigns.length" class="rw-empty">{{ tr('no_spin_campaigns', 'No campaigns yet. Create one to show the wheel on the home screen.') }}</p>
                    <div v-else class="sw-list">
                        <article v-for="c in campaigns" :key="c.id" class="sw-item" :class="{ 'is-live': c.state === 'live' }">
                            <wheel-preview :segments="c.wheel" :theme="c.theme" variant="mini" class="sw-item-wheel" />
                            <div class="sw-item-body">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <h6 class="sw-item-name">{{ c.name }}</h6>
                                    <span class="rw-badge" :class="'is-' + c.state">{{ stateText(c.state) }}</span>
                                </div>
                                <p class="sw-item-meta">{{ c.title }} · {{ c.segments }} {{ tr('segments', 'segments') }} · {{ periodText(c) }}</p>
                                <p class="sw-item-meta">{{ tr('spins', 'Spins') }} <b>{{ c.spins }}</b> · {{ tr('wins', 'Wins') }} <b>{{ c.wins }}</b> · {{ tr('wallet_given', 'Wallet given') }} <b>{{ money(c.wallet) }}</b></p>
                            </div>
                            <div class="sw-item-actions">
                                <div v-if="canEdit" class="form-check form-switch m-0" :title="tr('live', 'Live')">
                                    <input :id="'swc' + c.id" class="form-check-input" type="checkbox" role="switch" :checked="!!c.is_active" @change="toggle(c, $event.target.checked)">
                                    <label class="visually-hidden" :for="'swc' + c.id">{{ tr('switch_on', 'Switch on') }} {{ c.name }}</label>
                                </div>
                                <button type="button" class="btn btn-sm rw-icon" :aria-label="tr('edit', 'Edit') + ' ' + c.name" @click="$router.push(LIST + '/' + c.id + '/edit')"><i :class="canEdit ? 'bi bi-pencil' : 'bi bi-eye'"></i></button>
                                <template v-if="canEdit">
                                    <button type="button" class="btn btn-sm rw-icon" :aria-label="tr('clone', 'Clone') + ' ' + c.name" @click="clone(c)"><i class="bi bi-files"></i></button>
                                    <button type="button" class="btn btn-sm rw-icon is-danger" :aria-label="tr('delete', 'Delete') + ' ' + c.name" @click="remove(c)"><i class="bi bi-trash"></i></button>
                                </template>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </template>

        <!-- ============ Campaign editor (UI builder) ============ -->
        <form v-else class="sw-editor" @submit.prevent="save">
            <div class="sw-editor-head">
                <button type="button" class="btn btn-sm rw-icon" :aria-label="tr('back', 'Back')" @click="close"><i class="bi bi-arrow-left"></i></button>
                <h5 class="mb-0">{{ form.id ? tr('edit_spin_campaign', 'Edit campaign') : tr('new_spin_campaign', 'New spin the wheel campaign') }}</h5>
                <span class="flex-grow-1"></span>
                <b-button type="button" variant="outline-secondary" size="sm" @click="close">{{ __('cancel', 'Cancel') }}</b-button>
                <b-button v-if="canEdit" type="submit" variant="primary" size="sm" :disabled="saving"><b-spinner v-if="saving" small /><i v-else class="bi bi-check2"></i> {{ __('save', 'Save') }}</b-button>
            </div>

            <div class="sw-cols" :class="'is-' + previewSize">
                <div class="card mb-0">
                    <div class="sw-sections" role="tablist">
                        <button v-for="s in sections" :key="s.key" type="button" role="tab" :aria-selected="section === s.key ? 'true' : 'false'"
                            :class="{ 'is-active': section === s.key }" @click="section = s.key"><i :class="s.icon" aria-hidden="true"></i>{{ s.label }}</button>
                    </div>
                    <fieldset class="card-body" :disabled="!canEdit">

                        <!-- Details -->
                        <div v-show="section === 'details'" class="sw-form">
                            <div><label class="form-label" for="sw_name">{{ tr('campaign_name', 'Campaign name') }} *</label>
                                <input id="sw_name" class="form-control" maxlength="100" required v-model.trim="form.name"><small class="rw-hint">{{ tr('campaign_name_hint', 'Only admins see this.') }}</small></div>
                            <div><label class="form-label" for="sw_title">{{ tr('title_shown', 'Title shown to customers') }} *</label>
                                <input id="sw_title" class="form-control" maxlength="100" required v-model.trim="form.title"></div>
                            <div><label class="form-label" for="sw_sub">{{ tr('subtitle', 'Subtitle') }}</label>
                                <input id="sw_sub" class="form-control" maxlength="200" v-model.trim="form.subtitle"></div>
                            <div><label class="form-label" for="sw_btn">{{ tr('spin_button_text', 'Spin button text') }}</label>
                                <input id="sw_btn" class="form-control" maxlength="30" v-model.trim="form.button_text"></div>
                            <div class="sw-two">
                                <div><label class="form-label" for="sw_start">{{ tr('start_date', 'Start date') }}</label><input id="sw_start" type="datetime-local" class="form-control" v-model="form.start_at"></div>
                                <div><label class="form-label" for="sw_end">{{ tr('end_date', 'End date') }}</label><input id="sw_end" type="datetime-local" class="form-control" v-model="form.end_at"></div>
                            </div>
                            <small class="rw-hint">{{ tr('leave_empty_for_no_date_limit', 'Leave empty for no date limit.') }}</small>
                            <div><label class="form-label" for="sw_terms">{{ tr('terms_and_conditions', 'Terms and conditions') }}</label>
                                <textarea id="sw_terms" class="form-control" rows="4" maxlength="3000" v-model="form.terms"></textarea></div>
                        </div>

                        <!-- Rules -->
                        <div v-show="section === 'rules'">
                            <div class="rw-row"><label for="sw_pd">{{ tr('spins_per_day', 'Spins per customer per day') }}<small>{{ tr('spins_per_day_hint', '0 = no daily limit.') }}</small></label>
                                <input id="sw_pd" type="number" min="0" max="100" class="form-control rw-num" v-model.number="form.spins_per_day"></div>
                            <div class="rw-row"><label for="sw_mx">{{ tr('max_spins_per_user', 'Spins per customer in total') }}<small>{{ tr('max_spins_per_user_hint', 'For the whole campaign. 0 = no limit.') }}</small></label>
                                <input id="sw_mx" type="number" min="0" class="form-control rw-num" v-model.number="form.max_spins_per_user"></div>
                            <div class="rw-row"><label for="sw_mo">{{ tr('min_delivered_orders', 'Delivered orders needed') }}<small>{{ tr('min_delivered_orders_hint', 'Only customers with this many delivered orders can spin. 0 = every signed-in customer.') }}</small></label>
                                <input id="sw_mo" type="number" min="0" max="1000" class="form-control rw-num" v-model.number="form.min_delivered_orders"></div>
                            <div class="rw-row"><label for="sw_bd">{{ tr('daily_wallet_budget', 'Daily wallet budget') }}<small>{{ tr('daily_wallet_budget_hint_wheel', 'When today\'s wallet prizes reach this, wallet segments stop winning until tomorrow. 0 = no limit.') }}</small></label>
                                <input id="sw_bd" type="number" min="0" step="0.01" class="form-control rw-num" v-model.number="form.daily_budget"></div>
                            <div class="rw-row"><label for="sw_px">{{ tr('coupon_code_prefix', 'Promo code prefix') }}<small>{{ tr('coupon_code_prefix_hint', 'Won codes look like PREFIX + 6 characters, e.g. SPINA7K2QD.') }}</small></label>
                                <input id="sw_px" class="form-control rw-num" maxlength="10" pattern="[A-Za-z0-9]*" v-model.trim="form.code_prefix"></div>
                        </div>

                        <!-- Prizes (segments) -->
                        <div v-show="section === 'prizes'">
                            <p class="rw-desc mb-2">{{ tr('spin_segments_desc_pct', 'Segments in wheel order, clockwise from the pointer. Give each active segment its chance in %; together they must make exactly 100%. Chances are never sent to the apps.') }}</p>
                            <p class="rw-desc mb-2 d-flex flex-wrap align-items-center gap-2">
                                <span>{{ form.design.segment_color_mode === 'custom' ? tr('segment_colours_own', 'Each segment uses the colour picked on its row.') : tr('segment_colours_auto', 'Segment colours come from the design. Pick a colour on any row to set your own.') }}</span>
                                <button v-if="form.design.segment_color_mode === 'custom'" type="button" class="btn btn-link btn-sm p-0" @click="form.design.segment_color_mode = 'design'">{{ tr('use_design_colours', 'Use design colours') }}</button>
                            </p>
                            <div v-for="(g, i) in segments" :key="g._k" class="sw-seg" :class="{ 'is-off': !g.status }">
                                <div class="sw-seg-main">
                                    <color-input class="sw-seg-color" :model-value="segColor(g)" @update:model-value="v => setSegColor(g, hex6(v))"
                                        :title="form.design.segment_color_mode === 'custom' ? '' : tr('segment_colour_from_design_pick', 'From the design. Pick a colour to set your own.')" :aria-label="tr('segment_color', 'Segment colour') + ' ' + (i + 1)" />
                                    <input class="form-control sw-seg-label" maxlength="60" required v-model.trim="g.label" :aria-label="tr('label', 'Label') + ' ' + (i + 1)" :placeholder="tr('label', 'Label')">
                                    <select class="form-select sw-seg-type" v-model="g.reward_type" :aria-label="tr('reward_type', 'Reward type') + ' ' + (i + 1)">
                                        <option value="wallet">{{ tr('wallet_cash', 'Wallet cash') }}</option>
                                        <option value="promo_code">{{ tr('promo_code', 'Promo code') }}</option>
                                        <option value="cashback">{{ tr('cashback_promo_code', 'Cashback promo code') }}</option>
                                        <option value="none">{{ tr('no_luck', 'No luck') }}</option>
                                    </select>
                                    <div class="sw-seg-actions">
                                        <button type="button" class="btn btn-sm rw-icon" :disabled="i === 0" :aria-label="tr('move_up', 'Move up')" @click="move(i, -1)"><i class="bi bi-arrow-up"></i></button>
                                        <button type="button" class="btn btn-sm rw-icon" :disabled="i === segments.length - 1" :aria-label="tr('move_down', 'Move down')" @click="move(i, 1)"><i class="bi bi-arrow-down"></i></button>
                                        <button type="button" class="btn btn-sm rw-icon is-danger" :disabled="segments.length <= meta.min_segments" :aria-label="tr('delete', 'Delete')" @click="segments.splice(i, 1)"><i class="bi bi-trash"></i></button>
                                    </div>
                                </div>
                                <div class="sw-seg-grid">
                                    <div v-if="g.reward_type !== 'none'"><label class="form-label" :for="'sv' + g._k">{{ g.reward_type === 'wallet' ? tr('wallet_amount', 'Wallet amount') : g.reward_type === 'cashback' ? (g.value_type === 'percentage' ? tr('cashback_percentage', 'Cashback %') : tr('cashback_amount', 'Cashback amount')) : (g.value_type === 'percentage' ? tr('discount_percentage', 'Discount %') : tr('discount_amount', 'Discount amount')) }}</label>
                                        <input :id="'sv' + g._k" type="number" min="0" step="0.01" :max="g.value_type === 'percentage' && g.reward_type !== 'wallet' ? 100 : null" class="form-control" v-model.number="g.value"></div>
                                    <template v-if="g.reward_type === 'promo_code' || g.reward_type === 'cashback'">
                                        <div><label class="form-label" :for="'st' + g._k">{{ g.reward_type === 'cashback' ? tr('cashback_type', 'Cashback type') : tr('discount_type', 'Discount type') }}</label>
                                            <select :id="'st' + g._k" class="form-select" v-model="g.value_type"><option value="amount">{{ tr('flat', 'Flat') }}</option><option value="percentage">{{ tr('percentage', 'Percentage') }}</option></select></div>
                                        <div v-if="g.value_type === 'percentage'"><label class="form-label" :for="'sm' + g._k">{{ g.reward_type === 'cashback' ? tr('max_cashback', 'Max cashback') : tr('max_discount', 'Max discount') }}</label>
                                            <input :id="'sm' + g._k" type="number" min="0" step="0.01" class="form-control" v-model.number="g.max_amount"></div>
                                        <div><label class="form-label" :for="'so' + g._k">{{ tr('min_order', 'Min. order') }}</label>
                                            <input :id="'so' + g._k" type="number" min="0" step="0.01" class="form-control" v-model.number="g.min_order_amount"></div>
                                        <div><label class="form-label" :for="'sd' + g._k">{{ tr('valid_days', 'Valid (days)') }}</label>
                                            <input :id="'sd' + g._k" type="number" min="1" max="365" class="form-control" v-model.number="g.validity_days"></div>
                                    </template>
                                    <div><label class="form-label" :for="'sw' + g._k">{{ tr('chance_percent', 'Chance (%)') }}</label>
                                        <div class="input-group">
                                            <input :id="'sw' + g._k" type="number" min="0" max="100" step="0.01" inputmode="decimal" class="form-control"
                                                :class="{ 'is-invalid': !chancesOk && Number(g.status) }" v-model.number="g.pct">
                                            <span class="input-group-text">%</span>
                                        </div></div>
                                    <div v-if="g.reward_type !== 'none'"><label class="form-label" :for="'sl' + g._k">{{ tr('winner_limit', 'Winner limit') }}<span v-if="g.won" class="sw-chance">{{ g.won }} {{ tr('won', 'won') }}</span></label>
                                        <input :id="'sl' + g._k" type="number" min="0" class="form-control" v-model.number="g.winner_limit" :placeholder="tr('no_limit', 'No limit')">
                                        <small v-if="g.won && Number(g.winner_limit) > 0 && Number(g.winner_limit) <= Number(g.won)" class="sw-limit-warn">{{ tr('winner_limit_reached', 'Already won :count times, so this prize stops appearing at once.').replace(':count', g.won) }}</small></div>
                                    <div class="sw-seg-on"><div class="form-check form-switch m-0">
                                        <input :id="'sa' + g._k" class="form-check-input" type="checkbox" role="switch" v-model="g.status" :true-value="1" :false-value="0">
                                        <label class="form-check-label" :for="'sa' + g._k">{{ tr('active', 'Active') }}</label></div></div>
                                </div>
                                <p v-if="g.reward_type === 'cashback'" class="rw-hint mb-0 mt-1">{{ tr('spin_cashback_hint', 'Creates a cashback promo code for the winner. On an order with this code nothing comes off the bill: the cashback goes to the wallet after the return period.') }}</p>
                            </div>
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                                <small class="rw-hint">{{ activeSegs.length }} / {{ meta.max_segments }} · {{ tr('win_chance', 'Win chance') }} {{ winChance }}% ·
                                    <span :class="chancesOk ? 'sw-total-ok' : 'sw-total-bad'">{{ tr('chances_total', 'Total') }} {{ fmtPct(totalPct) }}% / 100%</span></small>
                                <b-button class="d-inline-flex align-items-center justify-content-center gap-1" size="sm" variant="outline-primary" :disabled="segments.length >= meta.max_segments" @click="addSegment"><i class="bi bi-plus d-inline-flex align-items-center justify-content-center"></i>{{ tr('add_segment', 'Add segment') }}</b-button>
                            </div>
                        </div>

                        <!-- Design (UI builder) -->
                        <div v-show="section === 'design'">
                            <p class="rw-desc mb-2">{{ tr('stall_design_desc', 'The wheel is shown as a market stall. Every part takes a fixed shade of one palette, so it follows the colour you choose here.') }}</p>
                            <div class="rw-row"><span id="sw_cm_l"><b>{{ tr('colours', 'Colours') }}</b><small>{{ form.design.color_mode === 'fixed' ? tr('one_colour_hint', 'The same colour on every module.') : tr('module_colours_hint', 'Uses this module\'s theme colour (Theme settings) and follows it when it changes.') }}</small></span>
                                <seg-control v-model="form.design.color_mode" :options="[{ value: 'module', label: tr('module_wise', 'Module wise') }, { value: 'fixed', label: tr('one_colour', 'One colour') }]" labelled-by="sw_cm_l" /></div>
                            <div v-if="form.design.color_mode === 'fixed'" class="rw-row">
                                <span>{{ tr('main_colour', 'Main colour') }}<small>{{ tr('main_colour_hint', 'Shades 50–950 are made from it the same way as Theme settings.') }}</small></span>
                                <color-input class="sw-fixed-color" :model-value="form.design.fixed_color" show-hex @update:model-value="v => form.design.fixed_color = hex6(v)" />
                            </div>
                            <div class="rw-row"><span id="sw_rim_l">{{ tr('rim_style', 'Rim style') }}</span>
                                <seg-control v-model="form.design.rim_style" :options="rimOptions" labelled-by="sw_rim_l" /></div>
                            <p class="rw-sub">{{ tr('where_colours_go', 'Where each colour goes') }}</p>
                            <p class="rw-desc mb-2">{{ tr('part_colours_hint', 'Each part follows the palette shade shown. Pick a colour to change one part; Reset puts it back on the palette.') }}</p>
                            <div class="sw-roles">
                                <div v-for="r in colourRoles" :key="r.key" class="sw-role">
                                    <color-input :model-value="r.hex" @update:model-value="v => setPart(r.key, hex6(v))" />
                                    <span class="sw-role-t">{{ r.label }}<small>{{ r.custom ? tr('custom', 'Custom') : r.step }} · {{ r.hex }}</small></span>
                                    <button v-if="r.custom" type="button" class="btn btn-link btn-sm sw-reset" @click="setPart(r.key, null)" :aria-label="tr('reset', 'Reset') + ': ' + r.label">{{ tr('reset', 'Reset') }}</button>
                                </div>
                            </div>
                            <p v-if="labelContrast < 3" class="sw-warn" role="status">{{ tr('prize_text_low_contrast', 'Prize text is hard to read on some segments (:ratio:1, needs 3:1). Pick a lighter or darker text colour.').replace(':ratio', labelContrast.toFixed(1)) }}</p>
                            <div class="rw-row"><span id="sw_sc_l"><b>{{ tr('segment_colours', 'Segment colours') }}</b><small>{{ form.design.segment_color_mode === 'custom' ? tr('segment_colours_custom_hint', 'Pick a colour on each prize (Prizes tab).') : tr('segment_colours_design_hint', 'Darker palette shades with neutral greys, so white labels stay readable.') }}</small></span>
                                <seg-control v-model="form.design.segment_color_mode" :options="[{ value: 'design', label: tr('from_design', 'From design') }, { value: 'custom', label: tr('pick_each', 'Pick each') }]" labelled-by="sw_sc_l" /></div>
                            <p class="rw-sub">{{ tr('spin_button', 'Spin button') }}</p>
                            <div class="rw-row"><label for="sw_bc">{{ tr('same_radius_all_corners', 'Same radius for all corners') }}<small>{{ tr('same_radius_all_corners_hint', 'Turn off to set each corner.') }}</small></label>
                                <div class="form-check form-switch m-0"><input id="sw_bc" class="form-check-input" type="checkbox" role="switch" :checked="!form.design.button_corners" @change="setCornersLinked($event.target.checked)"></div></div>
                            <div v-if="!form.design.button_corners" class="rw-row"><label for="sw_br">{{ tr('corner_radius', 'Corner radius') }}<small>{{ form.design.button_radius }} px · {{ tr('corner_radius_hint', '0 square, 28 pill') }}</small></label>
                                <input id="sw_br" type="range" min="0" max="28" step="1" class="form-range sw-range" v-model.number="form.design.button_radius"></div>
                            <div v-else class="sw-corners">
                                <div v-for="i in [0, 1, 3, 2]" :key="i" class="rw-row"><label :for="'sw_bc' + i">{{ cornerLabels[i] }}<small>{{ form.design.button_corners[i] }} px</small></label>
                                    <input :id="'sw_bc' + i" type="range" min="0" max="28" step="1" class="form-range sw-range" v-model.number="form.design.button_corners[i]"></div>
                            </div>
                            <div class="rw-row"><label for="sw_bw">{{ tr('button_width', 'Width') }}<small>{{ tr('button_width_hint', ':n% of the stall, centred').replace(':n', form.design.button_width) }}</small></label>
                                <input id="sw_bw" type="range" min="40" max="100" step="5" class="form-range sw-range" v-model.number="form.design.button_width"></div>
                            <p class="rw-sub">{{ tr('animation_and_effects', 'Animation and effects') }}</p>
                            <p class="rw-desc mb-2">{{ tr('effects_hint', 'Try them in the live preview. Animations stop for people who turn off motion on their device.') }}</p>
                            <div v-for="e in effectGroups" :key="e.key" class="rw-row"><span :id="'sw_fx_' + e.key">{{ e.label }}<small v-if="e.hint">{{ e.hint }}</small></span>
                                <seg-control v-model="form.design[e.key]" :options="e.options" :labelled-by="'sw_fx_' + e.key" /></div>
                            <div class="rw-row"><label for="sw_sec">{{ tr('spin_duration', 'Spin time') }}<small>{{ form.theme.spin_seconds }} s</small></label>
                                <input id="sw_sec" type="range" min="3" max="10" step="1" class="form-range sw-range" v-model.number="form.theme.spin_seconds"></div>
                            <div v-for="f in effectKeys" :key="f.key" class="rw-row"><label :for="'te_' + f.key">{{ f.label }}<small v-if="f.hint">{{ f.hint }}</small></label>
                                <div class="form-check form-switch m-0"><input :id="'te_' + f.key" class="form-check-input" type="checkbox" role="switch" v-model="form.theme[f.key]" :true-value="1" :false-value="0"></div></div>
                        </div>

                        <!-- Placement -->
                        <div v-show="section === 'placement'">
                            <div class="rw-row"><label for="pl_popup"><b>{{ tr('home_popup', 'Popup on the home screen') }}</b><small>{{ tr('home_popup_hint', 'Opens by itself when the home screen opens.') }}</small></label>
                                <div class="form-check form-switch m-0"><input id="pl_popup" class="form-check-input" type="checkbox" role="switch" v-model="form.placement.home_popup" :true-value="1" :false-value="0"></div></div>
                            <template v-if="form.placement.home_popup">
                                <div class="rw-row"><span id="pl_freq_l">{{ tr('popup_frequency', 'Show the popup') }}</span>
                                    <seg-control v-model="form.placement.popup_frequency" :options="frequencyOptions" labelled-by="pl_freq_l" /></div>
                                <div class="rw-row"><label for="pl_delay">{{ tr('popup_delay', 'Delay (seconds)') }}</label>
                                    <input id="pl_delay" type="number" min="0" max="60" class="form-control rw-num" v-model.number="form.placement.popup_delay"></div>
                            </template>
                            <div class="rw-row"><label for="pl_float"><b>{{ tr('floating_button', 'Floating wheel button') }}</b><small>{{ tr('floating_button_hint', 'A small wheel on the home screen that opens the game.') }}</small></label>
                                <div class="form-check form-switch m-0"><input id="pl_float" class="form-check-input" type="checkbox" role="switch" v-model="form.placement.floating_button" :true-value="1" :false-value="0"></div></div>
                            <div v-if="form.placement.floating_button" class="rw-row"><span id="pl_pos_l">{{ tr('position', 'Position') }}</span>
                                <seg-control v-model="form.placement.floating_position" :options="[{ value: 'left', label: tr('left', 'Left') }, { value: 'right', label: tr('right', 'Right') }]" labelled-by="pl_pos_l" /></div>
                            <div class="rw-row"><label for="pl_banner"><b>{{ tr('home_banner', 'Banner in the home sections') }}</b></label>
                                <div class="form-check form-switch m-0"><input id="pl_banner" class="form-check-input" type="checkbox" role="switch" v-model="form.placement.home_banner" :true-value="1" :false-value="0"></div></div>
                            <div class="rw-row"><label for="pl_guest"><b>{{ tr('show_to_guests', 'Show to guests') }}</b><small>{{ tr('show_to_guests_hint', 'Guests see the wheel and are asked to sign in to spin.') }}</small></label>
                                <div class="form-check form-switch m-0"><input id="pl_guest" class="form-check-input" type="checkbox" role="switch" v-model="form.placement.show_to_guests" :true-value="1" :false-value="0"></div></div>
                        </div>
                    </fieldset>
                </div>

                <!-- Live preview -->
                <aside class="card mb-0 sw-preview">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h6 class="card-title mb-0">{{ tr('live_preview', 'Live preview') }}</h6>
                        <seg-control v-model="previewMode" :options="previewOptions" labelled-by="" :aria-label="tr('preview', 'Preview')" />
                    </div>
                    <div class="card-body">
                        <div v-if="previewMode === 'popup'" class="sw-preview-bar">
                            <seg-control v-model="previewDevice" :options="deviceOptions" labelled-by="" :aria-label="tr('preview_device', 'Device')" />
                            <seg-control v-model="previewDark" :options="[{ value: 'light', label: tr('light', 'Light') }, { value: 'dark', label: tr('dark', 'Dark') }]" labelled-by="" :aria-label="tr('app_theme', 'App theme')" />
                        </div>
                        <stall-preview v-if="previewMode === 'popup'" ref="stall" :palette="palette" :colors="form.design.colors" :segment-colors="customSegColors" :rim="form.design.rim_style" :dark="previewDark === 'dark'" :device="previewDevice"
                            :segments="stallSegs" :title="form.title" :subtitle="form.subtitle" :button-text="form.button_text" :spins-per-day="Number(form.spins_per_day) || 0"
                            :spin-seconds="Number(form.theme.spin_seconds) || 5" :effects="form.design" :confetti="!!Number(form.theme.confetti)" :code-prefix="form.code_prefix || 'SPIN'" :currency="$currency || ''" @spin="testSpin" @done="spinDone" />
                        <div v-else class="sw-phone">
                            <div class="sw-phone-screen">
                                <div class="sw-skel sw-skel-bar"></div>
                                <div class="sw-skel sw-skel-hero"></div>
                                <wheel-preview v-if="previewMode === 'banner'" :segments="previewSegs" :theme="appTheme" :title="form.title" :subtitle="form.subtitle"
                                    :button-text="form.button_text" variant="banner" class="sw-banner" @spin="testSpin" ref="bannerWheel" @done="spinDone" />
                                <div class="sw-skel-row"><div class="sw-skel"></div><div class="sw-skel"></div><div class="sw-skel"></div></div>
                                <div class="sw-skel sw-skel-hero"></div>
                                <button v-if="previewMode === 'floating'" type="button" class="sw-float" :class="'is-' + form.placement.floating_position"
                                    :aria-label="tr('open_wheel', 'Open the wheel')" @click="previewMode = 'popup'">
                                    <wheel-preview :segments="previewSegs" :theme="appTheme" variant="icon" />
                                </button>
                            </div>
                        </div>
                        <p class="sw-result" role="status" aria-live="polite">{{ testResult || tr('test_spin_hint', 'Press the spin button to test the wheel. Nothing is given in the preview.') }}</p>
                    </div>
                </aside>
            </div>
        </form>
    </div>
</template>

<script>
import axios from 'axios';
import { h } from 'vue';
import WheelPreview from './WheelPreview.vue';
import { applySidebarMode, getSidebarMode, isDesktopSidebar } from '../../utils/sidebarMode';
import StallPreview from './StallPreview.vue';
import ColorInput from '../HomeBuilder/components/ColorInput.vue';
import { buildStall, makePalette, NEUTRAL, contrast } from './stallTheme';

const SegControl = {
    name: 'SegControl',
    props: { modelValue: String, options: Array, labelledBy: String, disabled: Boolean },
    emits: ['update:modelValue'],
    render() {
        return h('span', { class: 'rw-seg', role: 'radiogroup', 'aria-labelledby': this.labelledBy || undefined },
            this.options.map(o => h('button', {
                key: o.value, type: 'button', role: 'radio', 'aria-checked': this.modelValue === o.value ? 'true' : 'false',
                class: { on: this.modelValue === o.value }, disabled: this.disabled,
                onClick: () => this.$emit('update:modelValue', o.value),
            }, o.label)));
    },
};

const PALETTE = ['#ef4444', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316', '#6366f1', '#84cc16', '#0ea5e9', '#e11d48'];
const LIST = '/rewards/spin_wheel';
const SECTIONS = ['details', 'rules', 'prizes', 'design', 'placement'];
let key = 0;

export default {
    name: 'SpinWheelCampaigns',
    components: { WheelPreview, StallPreview, SegControl, ColorInput },
    props: { stats: { type: Object, default: () => ({}) } },
    data() {
        return {
            LIST,
            loading: true, saving: false, campaigns: [],
            meta: { theme_defaults: {}, design_defaults: {}, rim_styles: [], module_palette: null, placement_defaults: {}, min_segments: 2, max_segments: 12 },
            form: null, segments: [], section: 'details', previewMode: 'popup', previewDevice: 'mobile', previewDark: 'light', testResult: '',
        };
    },
    computed: {
        editing() { return !!this.form; },
        /** Settings | preview split: 50 / 50, and the preview a bit wider for the Website frame (as in the Home builder). */
        previewSize() { return this.previewMode === 'popup' && this.previewDevice === 'web' ? 'wide' : 'half'; },
        canEdit() { return this.$can ? this.$can('manage_rewards') : true; },
        sections() {
            return [
                { key: 'details', label: this.tr('details', 'Details'), icon: 'bi bi-card-text' },
                { key: 'rules', label: this.tr('spin_rules', 'Rules'), icon: 'bi bi-sliders' },
                { key: 'prizes', label: this.tr('prizes', 'Prizes'), icon: 'bi bi-gift' },
                { key: 'design', label: this.tr('design', 'Design'), icon: 'bi bi-palette' },
                { key: 'placement', label: this.tr('placement', 'Placement'), icon: 'bi bi-phone' },
            ];
        },
        rimOptions() {
            const names = { pegs: this.tr('rim_pegs', 'Pegs'), studs: this.tr('rim_studs', 'Studs'), gloss: this.tr('rim_glossy', 'Glossy'), metal: this.tr('rim_metallic', 'Metallic'), marquee: this.tr('rim_marquee', 'Marquee'), candy: this.tr('rim_candy', 'Candy') };
            return (this.meta.rim_styles || []).map(k => ({ value: k, label: names[k] || k }));
        },
        cornerLabels() {
            return [this.tr('corner_top_left', 'Top left'), this.tr('corner_top_right', 'Top right'), this.tr('corner_bottom_right', 'Bottom right'), this.tr('corner_bottom_left', 'Bottom left')];
        },
        effectGroups() {
            const o = (pairs) => pairs.map(([value, label]) => ({ value, label }));
            return [
                { key: 'spin_effect', label: this.tr('spin_effect', 'Spin'), hint: this.tr('spin_effect_hint', 'How the wheel slows down and stops.'),
                    options: o([['smooth', this.tr('fx_smooth', 'Smooth')], ['bounce', this.tr('fx_bounce_back', 'Bounce back')], ['ticks', this.tr('fx_peg_ticks', 'Peg ticks')]]) },
                { key: 'tag_effect', label: this.tr('deal_tag_effect', 'Deal tag'), hint: this.tr('deal_tag_effect_hint', 'The price tag while it waits for a spin.'),
                    options: o([['swing', this.tr('fx_swing', 'Swing')], ['wiggle', this.tr('fx_wiggle', 'Wiggle')], ['bounce', this.tr('fx_bounce', 'Bounce')], ['glow', this.tr('fx_glow', 'Glow')], ['none', this.tr('none', 'None')]]) },
                { key: 'idle_effect', label: this.tr('idle_effect', 'Wheel while waiting'),
                    options: o([['sway', this.tr('fx_sway', 'Sway')], ['turn', this.tr('fx_slow_turn', 'Slow turn')], ['none', this.tr('fx_still', 'Still')]]) },
                { key: 'button_effect', label: this.tr('button_effect', 'Spin button'),
                    options: o([['pulse', this.tr('fx_pulse', 'Pulse')], ['shine', this.tr('fx_shine', 'Shine')], ['none', this.tr('none', 'None')]]) },
                { key: 'reveal_effect', label: this.tr('reveal_effect', 'Prize reveal'), hint: this.tr('reveal_effect_hint', 'Confetti on a win follows the switch below.'),
                    options: o([['slide', this.tr('fx_slide_up', 'Slide up')], ['pop', this.tr('fx_pop', 'Pop')]]) },
            ];
        },
        deviceOptions() {
            return [{ value: 'mobile', label: this.tr('mobile', 'Mobile') }, { value: 'tablet', label: this.tr('tablet', 'Tablet') }, { value: 'web', label: this.tr('website', 'Website') }];
        },
        /** Primary palette (50-950) the design is coloured from: this module's theme palette, or one made from the fixed colour. */
        palette() {
            const f = this.form && this.form.design;
            if (f && f.color_mode === 'fixed' && /^#[0-9a-fA-F]{6}$/.test(f.fixed_color || '')) return makePalette(f.fixed_color);
            return this.meta.module_palette || makePalette('#ff9900');
        },
        stall() { return buildStall(this.palette, this.form ? this.form.design.rim_style : 'pegs', false, Math.max(this.segments.length, 1), this.form ? this.form.design.colors : {}); },
        /** Lowest contrast of the prize text on any active segment (the readability check under the part colours). */
        labelContrast() {
            const segs = this.customSegColors || this.activeSegs.map(g => this.stall.segs[this.segments.indexOf(g)]);
            const valid = segs.filter(c => /^#[0-9a-fA-F]{6}$/.test(c || ''));
            return valid.length ? Math.min(...valid.map(c => contrast(this.stall.label, c))) : 21;
        },
        customSegColors() { return this.form && this.form.design.segment_color_mode === 'custom' ? this.activeSegs.map(g => g.color) : null; },
        /** The colour keys the apps read today, filled from the palette (same as SpinWheelService::stallColors on save / in the API). */
        appTheme() {
            const p = this.palette, c = this.stall;
            const o = this.form.design.colors || {};
            return { ...this.form.theme, style: 'gradient', background: o.frame || p[900], background_2: p[700], rim: c.rim, segment_border: o.board || p[50], pointer: o.tag || o.awning || p[500],
                lights: this.form.design.rim_style === 'marquee' ? 1 : 0, light_color: c.bulb, label_color: c.label, hub_color: c.sign, button_bg: c.strong,
                button_text_color: c.strongText, title_color: NEUTRAL[50], subtitle_color: p[100] };
        },
        colourRoles() {
            const p = this.palette, o = this.form.design.colors || {};
            const base = buildStall(p, this.form.design.rim_style, false, 1);
            return [['awning', this.tr('role_awning_rim2', 'Awning, rim'), p[500], '500'], ['tag', this.tr('role_price_tag', 'Price tag'), o.awning || p[500], this.tr('like_awning', 'as awning')],
                ['label', this.tr('role_prize_text', 'Prize text'), NEUTRAL[50], this.tr('white', 'white')], ['board', this.tr('role_board', 'Board'), p[50], '50'], ['sign', this.tr('role_sign_hub', 'Sign, hub'), p[800], '800'],
                ['frame', this.tr('role_frame', 'Frame'), p[900], '900'], ['button', this.tr('role_button', 'Button, tickets'), base.strong, '≥ 4.5:1'], ['bulbs', this.tr('role_bulbs', 'Bulbs'), p[200], '200']]
                .map(([key, label, hex, step]) => ({ key, label, step, hex: o[key] || hex, custom: !!o[key] }));
        },
        effectKeys() {
            return [
                { key: 'confetti', label: this.tr('confetti_on_win', 'Confetti on a win') },
                { key: 'sound', label: this.tr('spin_sound', 'Sound') },
                { key: 'vibrate', label: this.tr('vibrate_on_stop', 'Vibrate when it stops (apps)') },
            ];
        },
        frequencyOptions() {
            return [{ value: 'once', label: this.tr('once', 'Once') }, { value: 'daily', label: this.tr('once_a_day', 'Once a day') }, { value: 'every_visit', label: this.tr('every_visit', 'Every visit') }];
        },
        previewOptions() {
            return [{ value: 'popup', label: this.tr('popup', 'Popup') }, { value: 'banner', label: this.tr('banner', 'Banner') }, { value: 'floating', label: this.tr('floating', 'Floating') }];
        },
        activeSegs() { return this.segments.filter(g => Number(g.status)); },
        previewSegs() { return this.activeSegs.map(g => ({ label: g.label || '…', color: this.customSegColors ? g.color : this.stall.segs[this.segments.indexOf(g)] })); },
        stallSegs() { return this.activeSegs.map(g => ({ label: g.label || '…', reward_type: g.reward_type, value: g.value })); },
        /** Chances are entered in % (out of 100) and saved in `weight` as hundredths of a percent (100 % = 10000). */
        totalPct() { return Math.round(this.activeSegs.reduce((a, g) => a + Number(g.pct || 0), 0) * 100) / 100; },
        chancesOk() { return Math.abs(this.totalPct - 100) < 0.001; },
        winChance() {
            return this.fmtPct(this.activeSegs.filter(g => g.reward_type !== 'none').reduce((a, g) => a + Number(g.pct || 0), 0));
        },
    },
    watch: {
        /** Like the Home / Page builder: the admin sidebar folds away while a campaign is open, for more room. */
        editing(on) { this.foldSidebar(on); },
        '$route.path'() { if (this.$route.meta.rewardTab === 'spin') this.syncRoute(); },
        /** The editor tab is in the address too (?tab=details | rules | prizes | design | placement). */
        section(t) {
            if (this.$route.meta.spinEdit && this.form && this.$route.query.tab !== t) this.$router.replace({ query: { ...this.$route.query, tab: t } }).catch(() => {});
        },
        '$route.query.tab'(t) { if (this.form && SECTIONS.includes(t) && t !== this.section) this.section = t; },
    },
    created() { this.syncRoute(); },
    beforeUnmount() { this.foldSidebar(false); },
    methods: {
        /** On: one radius for every corner. Off: four corners, each starting from the current radius. */
        setCornersLinked(on) {
            const r = Number(this.form.design.button_radius) || 0;
            this.form.design.button_corners = on ? null : [r, r, r, r];
        },
        /**
         * While a campaign is open the side menu becomes the icon rail (Minimize) for more room, without changing the
         * admin's saved Show / Minimize / Hide choice; closing the editor puts that choice back. Desktop only.
         */
        foldSidebar(on) {
            if (!this._refold) this._refold = () => { if (this.form && isDesktopSidebar() && getSidebarMode() === 'show') applySidebarMode('mini'); };
            window[on ? 'addEventListener' : 'removeEventListener']('resize', this._refold);   // the panel re-applies the saved mode on resize
            if (!isDesktopSidebar() || getSidebarMode() !== 'show') return;
            applySidebarMode(on ? 'mini' : getSidebarMode());
        },
        tr(k, fallback) { const v = this.__(k); return v && v !== k ? v : fallback; },
        money(v) { return (this.$currency || '') + (this.$money ? this.$money(v || 0) : Number(v || 0).toFixed(2)); },
        err(e) { this.showError((e && e.response && e.response.data && e.response.data.message) || this.tr('something_went_wrong', 'Something went wrong')); },
        stateText(s) { return { live: this.tr('live', 'Live'), scheduled: this.tr('scheduled', 'Scheduled'), ended: this.tr('ended', 'Ended'), inactive: this.tr('inactive', 'Off') }[s] || s; },
        /** The shared picker may add opacity (#RRGGBBAA); the wheel uses solid colours, so keep #RRGGBB. */
        hex6(v) { const m = /^#?([0-9a-fA-F]{6})/.exec(String(v || '').trim()); return m ? '#' + m[1].toLowerCase() : null; },
        /** Override one stall part's colour (null = back to the palette shade). */
        setPart(k, v) {
            const o = { ...(this.form.design.colors || {}) };
            if (v) o[k] = v; else delete o[k];
            this.form.design.colors = o;
        },
        designOf(defaults, saved) {
            const d = { ...defaults, ...(saved || {}) };
            d.colors = d.colors && !Array.isArray(d.colors) ? { ...d.colors } : {};
            return d;
        },
        segColor(g) {
            const i = this.segments.indexOf(g);   // the colour follows the prize's place among all prizes, on or off
            return this.form.design.segment_color_mode === 'custom' || i < 0 ? (g.color || '#3b82f6') : this.stall.segs[i];
        },
        /** A colour picked on a prize row: switch to own segment colours, keeping the others as they look now. */
        setSegColor(g, v) {
            if (!v) return;
            if (this.form.design.segment_color_mode !== 'custom') {
                this.segments.forEach((x, i) => { x.color = this.stall.segs[i]; });
                this.form.design.segment_color_mode = 'custom';
            }
            g.color = v;
        },
        periodText(c) {
            const f = v => { const d = new Date(String(v).replace(' ', 'T')); return isNaN(d) ? v : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); };
            if (!c.start_at && !c.end_at) return this.tr('no_end_date', 'No end date');
            return (c.start_at ? f(c.start_at) : '…') + ' – ' + (c.end_at ? f(c.end_at) : '…');
        },
        fmtPct(v) { return (Math.round(Number(v || 0) * 100) / 100).toString(); },
        /**
         * Weights -> % for the editor. Saved sets are on the 100 % = 10000 scale; anything else (older weights, starter
         * rows) is turned into shares of the active total with the same odds, in steps of 0.01 % adding up to 100.
         */
        withPct(list) {
            const active = list.filter(g => Number(g.status));
            const total = active.reduce((a, g) => a + Number(g.weight || 0), 0);
            if (total === 10000 || total <= 0) return list.map(g => ({ ...g, pct: Number(g.weight || 0) / 100 }));
            const units = active.map(g => Number(g.weight || 0) * 10000 / total);
            const floor = units.map(Math.floor);
            let left = 10000 - floor.reduce((a, b) => a + b, 0);
            units.map((u, i) => [u - floor[i], i]).sort((a, b) => b[0] - a[0]).forEach(([, i]) => { if (left-- > 0) floor[i]++; });
            const byKey = new Map(active.map((g, i) => [g, floor[i] / 100]));
            return list.map(g => ({ ...g, pct: byKey.has(g) ? byKey.get(g) : Math.round(Number(g.weight || 0) * 10000 / total) / 100 }));
        },
        load() {
            this.loading = true;
            axios.get(this.$apiUrl + '/rewards/spin_wheel/campaigns').then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                const d = data.data;
                this.campaigns = d.campaigns;
                this.meta = { theme_defaults: d.theme_defaults, design_defaults: d.design_defaults, rim_styles: d.rim_styles, module_palette: d.module_palette, placement_defaults: d.placement_defaults, min_segments: d.min_segments, max_segments: d.max_segments };
            }).catch(this.err).finally(() => { this.loading = false; });
        },
        /**
         * The editor follows the address: /rewards/spin_wheel (list), /create (new) and /:id/edit, so a reload, a link
         * or the browser's back button open the same screen.
         */
        syncRoute() {
            if (!this.$route.meta.spinEdit) {
                if (this.form) this.form = null;
                this.load();
                return;
            }
            const id = Number(this.$route.params.id) || 0;
            if (this.form && (this.form.id || 0) === id) return;
            this.open(id);
        },
        open(id) {
            axios.get(this.$apiUrl + '/rewards/spin_wheel/campaign', { params: { id } }).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); this.close(); return; }
                const d = data.data;
                if (id && !d.campaign) { this.showError(this.tr('campaign_not_found', 'Campaign not found in this module.')); this.close(); return; }
                this.meta = { theme_defaults: d.theme_defaults, design_defaults: d.design_defaults, rim_styles: d.rim_styles, module_palette: d.module_palette, placement_defaults: d.placement_defaults, min_segments: d.min_segments, max_segments: d.max_segments };
                const c = d.campaign;
                this.form = c ? { ...c, theme: { ...d.theme_defaults, ...c.theme }, design: this.designOf(d.design_defaults, c.design), placement: { ...d.placement_defaults, ...c.placement } } : {
                    id: null, name: '', title: this.tr('spin_and_win', 'Spin & Win'), subtitle: '', button_text: this.tr('spin_button_default', 'SPIN'), terms: '', start_at: '', end_at: '',
                    spins_per_day: 1, max_spins_per_user: 0, min_delivered_orders: 0, daily_budget: 0, code_prefix: 'SPIN',
                    theme: { ...d.theme_defaults }, design: this.designOf(d.design_defaults), placement: { ...d.placement_defaults },
                };
                this.segments = this.withPct(c ? d.segments.map(g => ({ ...g, _k: ++key })) : this.starterSegments());
                this.section = SECTIONS.includes(this.$route.query.tab) ? this.$route.query.tab : 'details'; this.previewMode = 'popup'; this.previewDevice = 'mobile'; this.previewDark = 'light'; this.testResult = '';
                if (this.$route.query.tab !== this.section) this.$router.replace({ query: { ...this.$route.query, tab: this.section } }).catch(() => {});
            }).catch(this.err);
        },
        close() {
            if (this.$route.path !== LIST) this.$router.push(LIST).catch(() => {});
            else { this.form = null; this.load(); }
        },
        starterSegments() {
            const rows = [[this.tr('wheel_sample_10_cash', '10 Cash'), 'wallet', 10, 20], [this.tr('wheel_sample_try_again', 'Try again'), 'none', 0, 30], [this.tr('wheel_sample_5_off', '5% Off'), 'promo_code', 5, 20], [this.tr('wheel_sample_50_cash', '50 Cash'), 'wallet', 50, 3], [this.tr('wheel_sample_10_cashback', '10% Cashback'), 'cashback', 10, 12], [this.tr('wheel_sample_10_off', '10% Off'), 'promo_code', 10, 10]];
            return rows.map(([label, type, value, weight], i) => this.blank({ label, reward_type: type, value, weight, value_type: type === 'wallet' ? 'amount' : 'percentage', max_amount: type === 'wallet' ? 0 : 100, color: PALETTE[i] }));
        },
        blank(over = {}) {
            return { _k: ++key, id: null, label: '', reward_type: 'wallet', value_type: 'amount', value: 10, max_amount: 0, min_order_amount: 0, validity_days: 7, weight: 10, winner_limit: 0, status: 1, won: 0,
                color: PALETTE[this.segments.length % PALETTE.length], ...over };
        },
        addSegment() { this.segments.push({ ...this.blank(), pct: Math.max(0, Math.round((100 - this.totalPct) * 100) / 100) }); },
        move(i, d) { const s = this.segments.splice(i, 1)[0]; this.segments.splice(i + d, 0, s); },
        /** Preview only: picks a segment by weight here, like the server does, and turns the wheel to it. */
        testSpin() {
            const list = this.activeSegs;
            if (list.length < 2) return;
            const total = this.totalPct;
            let n = Math.random() * (total || list.length), idx = list.length - 1;
            for (let i = 0; i < list.length; i++) { n -= total ? Number(list[i].pct || 0) : 1; if (n < 0) { idx = i; break; } }
            this.testResult = this.tr('spinning', 'Spinning…');
            const w = this.previewMode === 'banner' ? this.$refs.bannerWheel : this.$refs.stall;
            if (w) w.spinTo(idx);
        },
        spinDone(i) {
            const g = this.activeSegs[i];
            if (!g) return;
            this.testResult = g.reward_type === 'none' ? this.tr('preview_no_luck', 'Stopped on') + ' "' + g.label + '" (' + this.tr('no_luck', 'No luck') + ')'
                : this.tr('preview_won', 'Won') + ' "' + g.label + '"';
        },
        save() {
            const bad = this.segments.find(g => !g.label);
            if (bad) { this.section = 'prizes'; this.showError(this.tr('segment_label_required', 'Every segment needs a label.')); return; }
            if (!this.form.name || !this.form.title) { this.section = 'details'; this.showError(this.tr('please_fill_required_fields', 'Please fill the required fields.')); return; }
            if (this.segments.some(g => Number(g.pct) < 0 || Number(g.pct) > 100 || g.pct === '' || g.pct === null)) {
                this.section = 'prizes'; this.showError(this.tr('chance_between_0_100', 'Each chance must be between 0 and 100%.')); return;
            }
            if (!this.chancesOk) {
                this.section = 'prizes';
                this.showError(this.tr('chances_must_total_100', 'The chances of the active segments must add up to exactly 100% (now :total%).').replace(':total', this.fmtPct(this.totalPct)));
                return;
            }
            this.saving = true;
            const body = { ...this.form, segments: this.segments.map(({ _k, won, created_at, updated_at, pct, ...g }) => ({ ...g, weight: Math.round(Number(pct || 0) * 100) })) };
            axios.post(this.$apiUrl + '/rewards/spin_wheel/campaigns/save', body).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                this.showMessage('success', data.message);
                this.close();
            }).catch(this.err).finally(() => { this.saving = false; });
        },
        toggle(c, on) {
            axios.post(this.$apiUrl + '/rewards/spin_wheel/campaigns/toggle', { id: c.id, active: on }).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); }
                else this.showMessage('success', data.message);
                this.load();
            }).catch(e => { this.err(e); this.load(); });
        },
        clone(c) {
            axios.post(this.$apiUrl + '/rewards/spin_wheel/campaigns/clone', { id: c.id }).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                this.showMessage('success', data.message);
                this.load();
            }).catch(this.err);
        },
        remove(c) {
            this.$swal.fire({
                title: this.__('are_you_sure'), text: this.tr('delete_spin_campaign_text', 'The campaign and its segments are deleted. Spins already played stay in the activity.'), icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure'), cancelButtonText: this.__('cancel'),
                confirmButtonColor: 'var(--theme-error-500)',             }).then(r => {
                if (!r.value) return;
                axios.post(this.$apiUrl + '/rewards/spin_wheel/campaigns/delete', { id: c.id }).then(({ data }) => {
                    if (data.status !== 1) { this.showError(data.message); return; }
                    this.showMessage('success', data.message);
                    this.load();
                }).catch(this.err);
            });
        },
    },
};
</script>

<style scoped>
.rw-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 14px; }
.rw-stats > div { border: 1px solid var(--ui-border); background: var(--ui-surface); border-radius: var(--ui-radius-sm, 8px); padding: 12px 14px; display: grid; gap: 2px; }
.rw-stats span { color: var(--ui-text-muted); font-size: 0.8rem; }
.rw-stats b { color: var(--ui-heading); font-size: 1.25rem; font-variant-numeric: tabular-nums; }
.rw-desc { color: var(--ui-text-muted); font-size: 0.82rem; margin: 4px 0 0; }
.rw-hint { color: var(--ui-text-muted); font-size: 0.78rem; }
.rw-empty { color: var(--ui-text-muted); text-align: center; padding: 14px 0; margin: 0; }
.rw-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 10px 0; border-bottom: 1px solid var(--ui-border); }
.rw-row:last-child { border-bottom: 0; }
.rw-row label, .rw-row > span:first-child { margin: 0; color: var(--ui-text); display: grid; }
.rw-row label b { color: var(--ui-heading); font-weight: 600; }
.rw-row small { color: var(--ui-text-muted); font-size: 0.78rem; }
.rw-num { width: 130px; flex-shrink: 0; }
.rw-sub { margin: 14px 0 6px; padding-top: 12px; border-top: 1px solid var(--ui-border); color: var(--ui-heading); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.03em; }
.rw-icon { color: var(--ui-text-muted); border: 1px solid transparent; }
.rw-icon:hover:not(:disabled) { color: var(--ui-heading); border-color: var(--ui-border); background: var(--ui-surface-muted); }
.rw-icon.is-danger:hover:not(:disabled) { color: var(--theme-error-600); }
:global(body.theme-dark) .rw-icon.is-danger:hover:not(:disabled) { color: var(--theme-error-400); }
.rw-badge { display: inline-block; padding: 1px 9px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text-muted); }
.rw-badge.is-live { border-color: var(--theme-success-500); color: var(--theme-success-700); }
.rw-badge.is-scheduled { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
:global(body.theme-dark) .rw-badge.is-live { color: var(--theme-success-400); border-color: var(--theme-success-400); }
:global(body.theme-dark) .rw-badge.is-scheduled { color: var(--theme-primary-400); border-color: var(--theme-primary-400); }
:deep(.rw-seg) { display: inline-flex; flex-wrap: wrap; border: 1px solid var(--ui-border-strong); border-radius: 8px; overflow: hidden; }
:deep(.rw-seg button) { border: 0; border-inline-start: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); padding: 5px 12px; font-size: 0.82rem; }
:deep(.rw-seg button:first-child) { border-inline-start: 0; }
/* The selected option's frame follows the group's rounded ends (inner radius = 8px - 1px border), also right-to-left. */
:deep(.rw-seg button:first-child) { border-start-start-radius: 7px; border-end-start-radius: 7px; }
:deep(.rw-seg button:last-child) { border-start-end-radius: 7px; border-end-end-radius: 7px; }
:deep(.rw-seg button:hover:not(:disabled):not(.on)) { background: var(--ui-surface-muted); }
:deep(.rw-seg button.on) { background: var(--ui-primary-soft); color: var(--ui-heading); font-weight: 600; box-shadow: inset 0 0 0 1px var(--theme-primary-500); }
:deep(.rw-seg button:focus-visible) { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }

/* list */
.sw-list { display: grid; gap: 10px; }
.sw-item { display: flex; align-items: center; gap: 14px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); padding: 10px 12px; background: var(--ui-surface); }
.sw-item.is-live { border-color: var(--theme-success-500); }
:global(body.theme-dark) .sw-item.is-live { border-color: var(--theme-success-400); }
.sw-item-wheel { width: 72px; flex-shrink: 0; }
.sw-item-body { flex: 1; min-width: 0; }
.sw-item-name { margin: 0; color: var(--ui-heading); font-weight: 600; }
.sw-item-meta { margin: 2px 0 0; color: var(--ui-text-muted); font-size: 0.8rem; }
.sw-item-meta b { color: var(--ui-text); font-weight: 600; }
.sw-item-actions { display: flex; align-items: center; gap: 4px; }

/* editor */
.sw-editor-head { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; }
.sw-editor-head h5 { color: var(--ui-heading); }
.sw-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, 1fr); gap: 14px; align-items: start; }
.sw-cols.is-wide { grid-template-columns: minmax(0, 4fr) minmax(300px, 5fr); }
.sw-sections { display: flex; flex-wrap: wrap; gap: 2px; border-bottom: 1px solid var(--ui-border); padding: 6px 8px 0; }
.sw-sections button { display: inline-flex; align-items: center; gap: 6px; border: 0; border-bottom: 2px solid transparent; background: none; color: var(--ui-text-muted); padding: 8px 12px; font-size: 0.875rem; }
.sw-sections button:hover { color: var(--ui-heading); }
.sw-sections button.is-active { color: var(--ui-heading); font-weight: 600; border-bottom-color: var(--theme-primary-500); }
.sw-sections button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
fieldset { border: 0; min-width: 0; }
.sw-form { display: grid; gap: 12px; }
.sw-form .form-label { color: var(--ui-text); }
.sw-corners { display: grid; grid-template-columns: 1fr 1fr; column-gap: 16px; }
.sw-two { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.sw-seg { border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); padding: 10px; margin-bottom: 8px; background: var(--ui-surface); }
.sw-limit-warn { display: block; margin-top: 4px; font-size: .75rem; color: var(--theme-warning-700, #b45309); }
:global(body.theme-dark) .sw-limit-warn { color: var(--theme-warning-400, #fbbf24); }
.sw-seg.is-off { background: var(--ui-surface-muted); }
.sw-seg-main { display: flex; align-items: center; gap: 8px; }
.sw-seg-label { flex: 1; min-width: 0; }
.sw-seg-type { width: 150px; flex-shrink: 0; }
.sw-seg-actions { display: flex; gap: 2px; }
.sw-seg-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(132px, 1fr)); gap: 8px; margin-top: 8px; align-items: end; }
.sw-seg-grid .form-label { font-size: 0.76rem; color: var(--ui-text-muted); margin-bottom: 2px; display: flex; justify-content: space-between; gap: 4px; }
.sw-seg-on { padding-bottom: 6px; }
.sw-seg-on .form-check-label { color: var(--ui-text); font-size: 0.85rem; }
.sw-chance { color: var(--ui-heading); font-weight: 600; font-variant-numeric: tabular-nums; }
.sw-total-ok { color: var(--theme-success-600, var(--theme-success-500)); font-weight: 600; font-variant-numeric: tabular-nums; }
.sw-total-bad { color: var(--theme-error-500); font-weight: 600; font-variant-numeric: tabular-nums; }
.sw-color { width: 40px; height: 36px; padding: 3px; flex-shrink: 0; border-color: var(--ui-border-strong); }
.sw-colors { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 8px; }
.sw-color-row { display: flex; align-items: center; gap: 8px; margin: 0; color: var(--ui-text); font-size: 0.85rem; cursor: pointer; }
.sw-color-row span { display: grid; }
.sw-color-row small { color: var(--ui-text-muted); font-size: 0.72rem; font-family: var(--bs-font-monospace, monospace); }
.sw-range { width: 180px; }
.sw-roles { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 8px 12px; margin: 4px 0 8px; }
.sw-role { display: flex; align-items: center; gap: 8px; font-size: 0.82rem; color: var(--ui-text); min-width: 0; }
.sw-role-t { display: grid; line-height: 1.25; min-width: 0; }
.sw-role :deep(.hb-color), .sw-seg-color { flex: none; }
.sw-fixed-color { width: 170px; }
.sw-warn { margin: 0 0 8px; padding: 6px 10px; border-radius: 8px; border: 1px solid var(--theme-error-500); color: var(--theme-error-600); font-size: 0.8rem; }
:global(body.theme-dark) .sw-warn { color: var(--theme-error-400); border-color: var(--theme-error-400); }
.sw-reset { padding: 0 2px; font-size: 0.78rem; margin-left: auto; }
.sw-role small { color: var(--ui-text-muted); font-size: 0.72rem; font-variant-numeric: tabular-nums; }
.sw-preview-bar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-bottom: 10px; }

/* preview */
.sw-preview { position: sticky; top: 76px; }
.sw-phone { margin: 0 auto; max-width: 300px; border: 8px solid var(--ui-border-strong); border-radius: 30px; overflow: hidden; background: var(--ui-surface); }
.sw-phone-screen { position: relative; min-height: 520px; padding: 12px; display: grid; gap: 10px; align-content: start; background: var(--ui-surface-muted); }
.sw-skel { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 8px; height: 44px; }
.sw-skel-bar { height: 28px; }
.sw-skel-hero { height: 120px; }
.sw-skel-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.sw-skel-row .sw-skel { height: 70px; }
.sw-banner { border-radius: 12px; }
.sw-float { position: absolute; bottom: 18px; width: 58px; height: 58px; border-radius: 50%; border: 0; padding: 2px; background: none; filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.35)); }
.sw-float.is-right { right: 14px; }
.sw-float.is-left { left: 14px; }
.sw-float:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.sw-result { margin: 10px 0 0; text-align: center; color: var(--ui-text-muted); font-size: 0.82rem; min-height: 1.2em; }
@media (max-width: 1199.98px) { .sw-cols, .sw-cols.is-wide { grid-template-columns: 1fr; } .sw-preview { position: static; } }
@media (max-width: 575.98px) { .sw-corners { grid-template-columns: 1fr; } .rw-row { flex-wrap: wrap; } .rw-num { width: 100%; } .sw-two { grid-template-columns: 1fr; } .sw-seg-main { flex-wrap: wrap; } .sw-seg-type { width: 100%; } .sw-item { flex-wrap: wrap; } }
</style>
