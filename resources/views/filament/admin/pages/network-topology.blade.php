<x-filament-panels::page>
    @assets
        @vite('resources/css/network-topology.css')
    @endassets

    <div wire:poll.10s="poll">
        @if ($topologyError)
            <div class="nt-alert" role="alert">{{ $topologyError }}</div>
        @endif

        <div
            class="nt-page"
            x-load
            x-load-src="{{ \Illuminate\Support\Facades\Vite::asset('resources/js/network-topology.js') }}"
            x-data="networkTopology(@js($this->topologyData()))"
            @topology-updated.window="updateTopology($event.detail.topology)"
            wire:ignore
        >
            <div class="nt-summary" aria-label="Network statistics">
                <article class="nt-stat">
                    <div class="nt-stat-label">Total devices</div>
                    <div class="nt-stat-value" x-text="topology.stats.total_devices ?? 0">{{ data_get($this->topologyData(), 'stats.total_devices', 0) }}</div>
                    <div class="nt-stat-note"><span class="nt-dot nt-dot-active"></span><span x-text="`${topology.stats.active_devices ?? 0} active`"></span></div>
                </article>
                <article class="nt-stat">
                    <div class="nt-stat-label">Total routers</div>
                    <div class="nt-stat-value" x-text="topology.stats.total_routers ?? 0">{{ data_get($this->topologyData(), 'stats.total_routers', 0) }}</div>
                    <div class="nt-stat-note">Network gateways</div>
                </article>
                <article class="nt-stat">
                    <div class="nt-stat-label">Total bandwidth</div>
                    <div class="nt-stat-value"><span x-text="Number(topology.stats.bandwidth?.total ?? 0).toFixed(2)"></span><small x-text="topology.stats.bandwidth?.unit ?? 'Mbps'"></small></div>
                    <div class="nt-stat-note">Combined traffic</div>
                </article>
                <article class="nt-stat">
                    <div class="nt-stat-label">Average latency</div>
                    <div class="nt-stat-value"><span x-text="Number(topology.stats.latency?.average ?? 0).toFixed(1)"></span><small x-text="topology.stats.latency?.unit ?? 'ms'"></small></div>
                    <div class="nt-stat-note">Across reporting devices</div>
                </article>
                <article class="nt-stat">
                    <div class="nt-stat-label">IP utilization</div>
                    <div class="nt-stat-value"><span x-text="topology.stats.ip_utilization?.used ?? 0"></span><small x-text="`/ ${topology.stats.ip_utilization?.total ?? 0}`"></small></div>
                    <div class="nt-stat-note" x-text="`${ipUtilization.toFixed(1)}% used`"></div>
                    <div class="nt-progress" role="progressbar" aria-label="IP utilization" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="ipUtilization"><span :style="{ width: `${ipUtilization}%` }"></span></div>
                </article>
            </div>

            <section class="nt-panel" aria-labelledby="nt-map-heading">
                <div class="nt-panel-header">
                    <div><h2 id="nt-map-heading">Network map</h2><p>Explore connections between routers, IP pools and customer devices.</p></div>
                    <div class="nt-refresh">
                        <span x-text="updatedAt ? `Updated ${updatedAt}` : 'Auto-refresh every 10s'"></span>
                        <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="poll" wire:loading.attr="disabled" wire:target="poll">Refresh</x-filament::button>
                    </div>
                </div>
                <div class="nt-map-toolbar">
                    <div class="nt-legend" aria-label="Map legend">
                        <span><i class="nt-dot nt-dot-router"></i>Router</span><span><i class="nt-dot nt-dot-pool"></i>IP pool</span><span><i class="nt-dot nt-dot-active"></i>Active device</span><span><i class="nt-dot nt-dot-inactive"></i>Inactive device</span>
                    </div>
                    <label class="nt-label-toggle"><input type="checkbox" x-model="showLabels" @change="updateLabels()"> Show all labels</label>
                </div>
                <div class="nt-map" x-ref="map">
                    <div class="nt-empty" x-show="!topology.nodes.length">
                        <x-filament::icon icon="heroicon-o-globe-alt" class="nt-empty-icon" />
                        <h3>No network devices yet</h3><p>Add a router and assign devices or IP pools to see their connections here.</p>
                    </div>
                    <div class="nt-graph" x-ref="graph" x-show="topology.nodes.length" aria-label="Interactive network topology"></div>
                    <div class="nt-map-controls" x-cloak x-show="topology.nodes.length" aria-label="Map controls">
                        <button type="button" @click="zoomBy(1.3)" aria-label="Zoom in" title="Zoom in"><x-filament::icon icon="heroicon-o-plus" /></button>
                        <button type="button" @click="zoomBy(1 / 1.3)" aria-label="Zoom out" title="Zoom out"><x-filament::icon icon="heroicon-o-minus" /></button>
                        <button type="button" @click="fitGraph()" aria-label="Fit network to view" title="Fit to view"><x-filament::icon icon="heroicon-o-arrows-pointing-out" /></button>
                    </div>
                    <div class="nt-map-hint" x-cloak x-show="topology.nodes.length">Scroll to zoom · Drag to move · Select a node for details</div>
                    <div class="nt-selection" x-cloak x-show="selectedNode" aria-live="polite">
                        <div><strong x-text="selectedNode?.label"></strong><span x-text="[typeLabel(selectedNode?.type), selectedNode?.data?.ip_address ?? selectedNode?.data?.ip ?? selectedNode?.data?.network, selectedNode?.status].filter(Boolean).join(' · ')"></span></div>
                        <button type="button" @click="selectNode(null)" aria-label="Close node details"><x-filament::icon icon="heroicon-o-x-mark" /></button>
                    </div>
                </div>
            </section>

            <section class="nt-panel" aria-labelledby="nt-devices-heading">
                <div class="nt-panel-header">
                    <div><h2 id="nt-devices-heading">Connected devices <span class="nt-count" x-text="devices.length"></span></h2><p>Customer equipment assigned to your routers.</p></div>
                    <div class="nt-filters">
                        <div class="nt-search"><x-filament::icon icon="heroicon-o-magnifying-glass" /><input type="search" x-model.debounce.200ms="search" @input="page = 1" placeholder="Search device or IP…" aria-label="Search devices"></div>
                        <select x-model="statusFilter" @change="page = 1" aria-label="Filter devices by status">
                            <option value="">All statuses</option>
                            <template x-for="status in statuses" :key="status"><option :value="status" x-text="statusLabel(status)"></option></template>
                        </select>
                    </div>
                </div>
                <div class="nt-table-scroll">
                    <table class="nt-table">
                        <thead><tr><th scope="col">Device</th><th scope="col">Type</th><th scope="col">IP address</th><th scope="col">Status</th><th scope="col">Signal</th><th scope="col">Bandwidth</th></tr></thead>
                        <tbody>
                            <template x-for="device in paginatedDevices" :key="device.id">
                                <tr>
                                    <td class="nt-device-name" x-text="device.label || 'Unknown device'"></td><td x-text="typeLabel(device.type)"></td><td class="nt-ip" x-text="device.data?.ip_address || '—'"></td>
                                    <td><span class="nt-badge" :data-status="device.status"><i class="nt-dot"></i><span x-text="statusLabel(device.status)"></span></span></td>
                                    <td x-text="device.data?.signal_strength == null ? '—' : `${device.data.signal_strength} dBm`"></td><td x-text="formatBandwidth(device.data?.bandwidth_usage)"></td>
                                </tr>
                            </template>
                            <tr x-show="!filteredDevices.length"><td colspan="6" class="nt-table-empty" x-text="devices.length ? 'No devices match your search or status filter.' : 'No devices are assigned to a router yet.'"></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="nt-pagination">
                    <span aria-live="polite" x-text="filteredDevices.length ? `Showing ${(currentPage - 1) * pageSize + 1}–${Math.min(currentPage * pageSize, filteredDevices.length)} of ${filteredDevices.length} devices` : '0 devices'"></span>
                    <div><button type="button" @click="page = currentPage - 1" :disabled="currentPage <= 1">Previous</button><span x-text="`Page ${currentPage} of ${totalPages}`"></span><button type="button" @click="page = currentPage + 1" :disabled="currentPage >= totalPages">Next</button></div>
                </div>
            </section>
        </div>
    </div>
</x-filament-panels::page>
