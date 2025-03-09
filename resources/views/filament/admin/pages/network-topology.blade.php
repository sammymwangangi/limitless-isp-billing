<x-filament-panels::page>
    <div class="filament-page-content">
        <div class="space-y-6" 
             x-data="{
                topology: @js($this->topologyData()),
                updateTopology(newData) {
                    this.topology = newData;
                    this.$nextTick(() => this.renderTopology());
                },
                renderTopology() {
                    // D3.js rendering logic will be here
                }
             }"
             x-init="renderTopology()"
             @topology-updated.window="updateTopology($event.detail.topology)"
             wire:poll.10s="poll"
             wire:loading.class="opacity-50">
            
            <!-- Loading State -->
            <template x-if="!topology.nodes?.length">
                <div class="p-4 text-center text-gray-500">
                    Loading network topology data...
                </div>
            </template>

            <!-- Network Stats -->
            <template x-if="topology.nodes?.length">
                <div class="space-y-6">
                    <div class="grid grid-cols-5 gap-4">
                        <!-- Total Devices -->
                        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Devices</div>
                            <div class="mt-1 text-2xl font-semibold" x-text="topology.stats?.total_devices || 0"></div>
                            <div class="text-xs text-gray-500">
                                <span x-text="topology.stats?.active_devices || 0"></span> Active
                            </div>
                        </div>

                        <!-- Total Routers -->
                        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Routers</div>
                            <div class="mt-1 text-2xl font-semibold" x-text="topology.stats?.total_routers || 0"></div>
                        </div>

                        <!-- Total Bandwidth -->
                        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Bandwidth</div>
                            <div class="mt-1 text-2xl font-semibold">
                                <span x-text="Number(topology.stats?.bandwidth?.total || 0).toFixed(2)"></span>
                                <span x-text="topology.stats?.bandwidth?.unit || 'Mbps'"></span>
                            </div>
                        </div>

                        <!-- Average Latency -->
                        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Average Latency</div>
                            <div class="mt-1 text-2xl font-semibold">
                                <span x-text="Number(topology.stats?.latency?.average || 0).toFixed(1)"></span>
                                <span x-text="topology.stats?.latency?.unit || 'ms'"></span>
                            </div>
                        </div>

                        <!-- IP Utilization -->
                        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                            <div class="text-sm font-medium text-gray-500 dark:text-gray-400">IP Utilization</div>
                            <div class="mt-1 text-2xl font-semibold">
                                <span x-text="topology.stats?.ip_utilization?.used || 0"></span>/<span x-text="topology.stats?.ip_utilization?.total || 0"></span>
                            </div>
                            <div class="text-xs text-gray-500">
                                <span x-text="((topology.stats?.ip_utilization?.used || 0) / Math.max(1, topology.stats?.ip_utilization?.total || 1) * 100).toFixed(1)"></span>% Used
                            </div>
                        </div>
                    </div>

        <!-- Network Topology Visualization -->
        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800" style="height: 800px;">
            <div id="network-topology" class="h-full w-full"></div>
        </div>

        <!-- Device List -->
        <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
            <div class="mb-4 text-lg font-medium">Connected Devices</div>
            <div class="overflow-x-auto">
                <template x-if="!topology.nodes?.length">
                    <div class="p-4 text-center text-gray-500">
                        No devices found in the network topology.
                    </div>
                @else
                    <table class="w-full table-auto">
                        <thead>
                            <tr class="text-left text-sm font-medium text-gray-500 dark:text-gray-400">
                                <th class="px-4 py-2">Device</th>
                                <th class="px-4 py-2">Type</th>
                                <th class="px-4 py-2">IP Address</th>
                                <th class="px-4 py-2">Status</th>
                                <th class="px-4 py-2">Signal</th>
                                <th class="px-4 py-2">Bandwidth</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(data_get($this->topologyData, 'nodes', []) as $node)
                            @if(data_get($node, 'type') !== 'router' && data_get($node, 'type') !== 'ip_pool')
                                <tr class="border-b text-sm dark:border-gray-700">
                                    <td class="px-4 py-2">{{ data_get($node, 'label', 'Unknown') }}</td>
                                    <td class="px-4 py-2">{{ ucfirst(data_get($node, 'type', 'unknown')) }}</td>
                                    <td class="px-4 py-2">{{ data_get($node, 'data.ip_address', '-') }}</td>
                                    <td class="px-4 py-2">
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            'bg-green-100 text-green-800' => data_get($node, 'status') === 'active',
                                            'bg-yellow-100 text-yellow-800' => data_get($node, 'status') === 'warning',
                                            'bg-gray-100 text-gray-800' => !in_array(data_get($node, 'status'), ['active', 'warning']),
                                            'bg-red-100 text-red-800' => data_get($node, 'status') === 'error'
                                        ])>
                                            {{ ucfirst(data_get($node, 'status', 'unknown')) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2">{{ data_get($node, 'data.signal_strength', '-') }}</td>
                                    <td class="px-4 py-2">
                                        @if($bandwidth = data_get($node, 'data.bandwidth_usage'))
                                            {{ number_format($bandwidth / 1024 / 1024, 2) }} Mbps
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
            @endif
        </div>
    </div>

    @push('scripts')
        <script src="https://d3js.org/d3.v7.min.js" defer></script>
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('topology', () => ({
                const container = document.getElementById('network-topology');
                let simulation;

                function initSimulation(nodes, links) {
                    if (simulation) simulation.stop();
                    
                    return d3.forceSimulation(nodes)
                        .force('link', d3.forceLink(links).id(d => d.id))
                        .force('charge', d3.forceManyBody().strength(-400))
                        .force('center', d3.forceCenter(container.clientWidth / 2, container.clientHeight / 2));
                }

                function dragstarted(event) {
                    if (!event.active) simulation.alphaTarget(0.3).restart();
                    event.subject.fx = event.subject.x;
                    event.subject.fy = event.subject.y;
                }

                function dragged(event) {
                    event.subject.fx = event.x;
                    event.subject.fy = event.y;
                }

                function dragended(event) {
                    if (!event.active) simulation.alphaTarget(0);
                    event.subject.fx = null;
                    event.subject.fy = null;
                }

                Livewire.on('topology-updated', (event) => {
                    const topology = event.topology;
                    if (!topology?.nodes?.length || !topology?.links?.length) {
                        container.innerHTML = '<div class="flex items-center justify-center h-full"><div class="text-lg text-gray-500">No network topology data available</div></div>';
                        return;
                    }
                    
                    simulation = initSimulation(topology.nodes, topology.links);
                
                    // Clear existing visualization
                    container.innerHTML = '';
                    
                    const width = container.clientWidth;
                    const height = container.clientHeight;
                    
                    const svg = d3.select('#network-topology')
                        .append('svg')
                        .attr('width', width)
                        .attr('height', height);

                    // Draw links
                    const link = svg.append('g')
                        .selectAll('line')
                        .data(topology.links)
                        .join('line')
                        .attr('stroke', '#999')
                        .attr('stroke-opacity', 0.6)
                        .attr('stroke-width', d => Math.sqrt(d.value || 1));

                    // Draw nodes
                    const node = svg.append('g')
                        .selectAll('g')
                        .data(topology.nodes)
                        .join('g')
                        .call(d3.drag()
                            .on('start', dragstarted)
                            .on('drag', dragged)
                            .on('end', dragended));

                    // Add circles for nodes
                    node.append('circle')
                        .attr('r', 10)
                        .attr('fill', d => {
                            switch(d.type) {
                                case 'router': return '#4f46e5';
                                case 'ip_pool': return '#0891b2';
                                default: return d.status === 'active' ? '#059669' : '#dc2626';
                            }
                        });

                    // Add labels
                    node.append('text')
                        .text(d => d.label)
                        .attr('x', 12)
                        .attr('y', 3)
                        .style('font-size', '12px')
                        .style('fill', '#374151');

                    // Update positions on simulation tick
                    simulation.on('tick', () => {
                        link
                            .attr('x1', d => d.source.x)
                            .attr('y1', d => d.source.y)
                            .attr('x2', d => d.target.x)
                            .attr('y2', d => d.target.y);

                        node.attr('transform', d => `translate(${d.x},${d.y})`);
                    });
                });
            });
        </script>
    @endpush
</x-filament-panels::page>
