<x-filament-panels::page>
    <div class="space-y-6">
        <!-- Network Stats -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
            <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Devices</div>
                <div class="mt-1 text-2xl font-semibold">{{ $topology['stats']['total_devices'] }}</div>
                <div class="text-xs text-gray-500">{{ $topology['stats']['active_devices'] }} Active</div>
            </div>
            <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Routers</div>
                <div class="mt-1 text-2xl font-semibold">{{ $topology['stats']['total_routers'] }}</div>
            </div>
            <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Bandwidth</div>
                <div class="mt-1 text-2xl font-semibold">{{ number_format($topology['stats']['total_bandwidth'] / 1024 / 1024, 2) }} Mbps</div>
            </div>
            <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">IP Utilization</div>
                <div class="mt-1 text-2xl font-semibold">{{ $topology['stats']['ip_utilization']['used'] }}/{{ $topology['stats']['ip_utilization']['total'] }}</div>
                <div class="text-xs text-gray-500">
                    {{ number_format(($topology['stats']['ip_utilization']['used'] / max(1, $topology['stats']['ip_utilization']['total'])) * 100, 1) }}% Used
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
                <table class="w-full table-auto">
                    <thead>
                        <tr class="border-b text-left text-sm font-medium text-gray-500 dark:border-gray-700">
                            <th class="px-4 py-2">Device</th>
                            <th class="px-4 py-2">Type</th>
                            <th class="px-4 py-2">IP Address</th>
                            <th class="px-4 py-2">Status</th>
                            <th class="px-4 py-2">Signal</th>
                            <th class="px-4 py-2">Bandwidth</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($topology['nodes'] as $node)
                            @if($node['type'] !== 'router' && $node['type'] !== 'ip_pool')
                                <tr class="border-b text-sm dark:border-gray-700">
                                    <td class="px-4 py-2">{{ $node['label'] }}</td>
                                    <td class="px-4 py-2">{{ ucfirst($node['type']) }}</td>
                                    <td class="px-4 py-2">{{ $node['data']['ip_address'] ?? '-' }}</td>
                                    <td class="px-4 py-2">
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            'bg-green-100 text-green-800' => $node['status'] === 'active',
                                            'bg-yellow-100 text-yellow-800' => $node['status'] === 'warning',
                                            'bg-red-100 text-red-800' => $node['status'] === 'error',
                                        ])>
                                            {{ ucfirst($node['status']) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2">{{ $node['data']['signal_strength'] ?? '-' }}</td>
                                    <td class="px-4 py-2">
                                        @if(isset($node['data']['bandwidth_usage']))
                                            {{ number_format($node['data']['bandwidth_usage'] / 1024 / 1024, 2) }} Mbps
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @push('scripts')
        <script src="https://d3js.org/d3.v7.min.js"></script>
        <script>
            // Network topology visualization code will go here
            document.addEventListener('DOMContentLoaded', function() {
                const topology = @json($topology);
                const container = document.getElementById('network-topology');
                
                // Initialize D3.js visualization
                const width = container.clientWidth;
                const height = container.clientHeight;
                
                const svg = d3.select('#network-topology')
                    .append('svg')
                    .attr('width', width)
                    .attr('height', height);

                // Create the simulation
                const simulation = d3.forceSimulation(topology.nodes)
                    .force('link', d3.forceLink(topology.links).id(d => d.id))
                    .force('charge', d3.forceManyBody().strength(-300))
                    .force('center', d3.forceCenter(width / 2, height / 2));

                // Draw links
                const link = svg.append('g')
                    .selectAll('line')
                    .data(topology.links)
                    .join('line')
                    .attr('stroke', '#999')
                    .attr('stroke-opacity', 0.6)
                    .attr('stroke-width', d => Math.sqrt(d.value));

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

                // Update positions
                simulation.on('tick', () => {
                    link
                        .attr('x1', d => d.source.x)
                        .attr('y1', d => d.source.y)
                        .attr('x2', d => d.target.x)
                        .attr('y2', d => d.target.y);

                    node
                        .attr('transform', d => `translate(${d.x},${d.y})`);
                });

                // Drag functions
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

                // Real-time updates
                setInterval(async () => {
                    try {
                        const response = await fetch('/admin/network-topology/updates');
                        const updates = await response.json();
                        
                        // Update node statuses and data
                        node.select('circle')
                            .attr('fill', d => {
                                if (updates[d.id]) {
                                    d.status = updates[d.id].status;
                                    d.data = { ...d.data, ...updates[d.id] };
                                }
                                switch(d.type) {
                                    case 'router': return '#4f46e5';
                                    case 'ip_pool': return '#0891b2';
                                    default: return d.status === 'active' ? '#059669' : '#dc2626';
                                }
                            });
                    } catch (error) {
                        console.error('Error updating topology:', error);
                    }
                }, 5000);
            });
        </script>
    @endpush
</x-filament-panels::page>
