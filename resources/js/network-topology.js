import { select, forceSimulation, forceLink, forceManyBody, forceCenter, forceCollide, forceX, forceY, zoom, zoomIdentity, drag } from 'd3';

const infrastructure = node => ['router', 'ip_pool'].includes(node.type);
const normalize = data => ({ nodes: data?.nodes ?? [], links: data?.links ?? [], stats: data?.stats ?? {} });

export default function networkTopology(initialTopology) {
    // Keep D3 objects outside Alpine's reactive proxies. D3 mutates its own copies.
    let svg, layer, zoomBehavior, observer;
    let nodes = [], links = [], signature = null;

    return {
        topology: normalize(initialTopology),
        search: '',
        statusFilter: '',
        page: 1,
        pageSize: 15,
        showLabels: false,
        selectedNode: null,
        updatedAt: null,

        init() {
            this.$nextTick(() => {
                this.renderTopology();
                observer = new ResizeObserver(() => this.fitGraph());
                observer.observe(this.$refs.map);
            });
        },

        destroy() {
            observer?.disconnect();
            svg?.on('.zoom', null);
        },

        get devices() {
            return this.topology.nodes.filter(node => !infrastructure(node));
        },

        get statuses() {
            return [...new Set(this.devices.map(node => node.status || 'unknown'))].sort();
        },

        get filteredDevices() {
            const query = this.search.trim().toLowerCase();
            return this.devices.filter(node =>
                (!this.statusFilter || (node.status || 'unknown') === this.statusFilter)
                && (!query || [node.label, node.data?.ip_address, node.data?.mac_address, node.type]
                    .some(value => String(value ?? '').toLowerCase().includes(query)))
            );
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.filteredDevices.length / this.pageSize));
        },

        get currentPage() {
            return Math.max(1, Math.min(this.page, this.totalPages));
        },

        get paginatedDevices() {
            const start = (this.currentPage - 1) * this.pageSize;
            return this.filteredDevices.slice(start, start + this.pageSize);
        },

        get ipUtilization() {
            const { used = 0, total = 0 } = this.topology.stats.ip_utilization ?? {};
            return total > 0 ? Math.min(100, Math.max(0, used / total * 100)) : 0;
        },

        typeLabel(type) {
            return ({ cpe: 'CPE', ip_pool: 'IP pool', 'access-point': 'Access point' })[type]
                ?? this.statusLabel(type);
        },

        statusLabel(status) {
            return status ? status.charAt(0).toUpperCase() + status.slice(1).replaceAll('_', ' ') : 'Unknown';
        },

        formatBandwidth(value) {
            if (value == null) return '—';
            if (typeof value === 'object') {
                return value.total == null ? '—' : `${Number(value.total).toFixed(2)} ${value.unit || 'Mbps'}`;
            }
            return `${(Number(value) / 1024 / 1024).toFixed(2)} Mbps`;
        },

        updateTopology(data) {
            if (!data) return;
            this.topology = normalize(data);
            this.page = this.currentPage;
            this.selectedNode = this.topology.nodes.find(node => node.id === this.selectedNode?.id) ?? null;
            this.updatedAt = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            this.$nextTick(() => this.renderTopology());
        },

        renderTopology() {
            const container = this.$refs.graph;
            if (!container) return;

            if (!svg) {
                svg = select(container).append('svg').attr('role', 'group').attr('aria-label', 'Network nodes and connections');
                layer = svg.append('g');
                layer.append('g').attr('class', 'nt-links');
                layer.append('g').attr('class', 'nt-nodes');
                zoomBehavior = zoom().scaleExtent([0.1, 5]).on('zoom', event => layer.attr('transform', event.transform));
                svg.call(zoomBehavior).on('dblclick.zoom', null);
                svg.on('click', event => { if (event.target === svg.node()) this.selectNode(null); });
            }

            const previous = new Map(nodes.map(node => [node.id, node]));
            nodes = this.topology.nodes.map(node => ({
                ...node,
                x: previous.get(node.id)?.x,
                y: previous.get(node.id)?.y,
            }));
            const ids = new Set(nodes.map(node => node.id));
            links = this.topology.links.map(link => ({
                ...link,
                source: typeof link.source === 'object' ? link.source.id : link.source,
                target: typeof link.target === 'object' ? link.target.id : link.target,
            })).filter(link => ids.has(link.source) && ids.has(link.target));

            const nextSignature = JSON.stringify([nodes.map(node => node.id), links.map(link => [link.source, link.target])]);
            const changed = nextSignature !== signature;
            if (changed && nodes.length) {
                const simulation = forceSimulation(nodes)
                    .force('link', forceLink(links).id(node => node.id).distance(link => link.target.type === 'ip_pool' ? 100 : 65))
                    .force('charge', forceManyBody().strength(node => infrastructure(node) ? -500 : -55))
                    .force('collision', forceCollide(node => infrastructure(node) ? 38 : 12))
                    .force('center', forceCenter(0, 0))
                    .force('x', forceX(0).strength(0.03))
                    .force('y', forceY(0).strength(0.03))
                    .stop();
                simulation.tick(200);
            } else {
                const byId = new Map(nodes.map(node => [node.id, node]));
                links.forEach(link => { link.source = byId.get(link.source); link.target = byId.get(link.target); });
            }
            signature = nextSignature;

            layer.select('.nt-links').selectAll('line').data(links).join('line').attr('class', 'nt-link');
            const node = layer.select('.nt-nodes').selectAll('g').data(nodes, item => item.id).join(enter => {
                const group = enter.append('g').attr('class', 'nt-node').attr('tabindex', 0).attr('role', 'button');
                group.append('circle');
                group.append('text').attr('class', 'nt-node-label').attr('dy', '.35em');
                group.append('title');
                return group;
            });
            node.attr('aria-label', item => `${item.label}, ${this.typeLabel(item.type)}, ${this.statusLabel(item.status)}`)
                .on('click', (event, item) => { event.stopPropagation(); this.selectNode(item); })
                .on('keydown', (event, item) => {
                    if (['Enter', ' '].includes(event.key)) { event.preventDefault(); this.selectNode(item); }
                })
                .on('mouseenter', function () { select(this).select('text').attr('display', null); })
                .on('mouseleave', () => this.updateLabels())
                .call(drag().on('drag', (event, item) => { item.x = event.x; item.y = event.y; this.drawGraph(); }));
            node.select('circle').attr('r', item => item.type === 'router' ? 16 : item.type === 'ip_pool' ? 10 : 5)
                .attr('fill', item => item.type === 'router' ? '#6366f1' : item.type === 'ip_pool' ? '#0891b2' : item.status === 'active' ? '#10b981' : '#f59e0b');
            node.select('text').text(item => item.label || item.id)
                .attr('x', item => infrastructure(item) ? 22 : 10)
                .classed('is-infrastructure', infrastructure);
            node.select('title').text(item => `${item.label}\n${this.typeLabel(item.type)} · ${this.statusLabel(item.status)}`);
            this.drawGraph();
            this.updateLabels();
            if (changed) this.fitGraph();
        },

        drawGraph() {
            layer.selectAll('.nt-link').attr('x1', item => item.source.x).attr('y1', item => item.source.y)
                .attr('x2', item => item.target.x).attr('y2', item => item.target.y);
            layer.selectAll('.nt-node').attr('transform', item => `translate(${item.x},${item.y})`);
        },

        updateLabels() {
            layer?.selectAll('.nt-node-label').attr('display', item =>
                this.showLabels || infrastructure(item) || item.id === this.selectedNode?.id ? null : 'none');
            layer?.selectAll('.nt-node').classed('is-selected', item => item.id === this.selectedNode?.id);
        },

        selectNode(node) {
            this.selectedNode = node ? this.topology.nodes.find(item => item.id === node.id) : null;
            this.updateLabels();
        },

        zoomBy(factor) {
            if (svg) svg.call(zoomBehavior.scaleBy, factor);
        },

        fitGraph() {
            if (!svg || !nodes.length) return;
            const width = this.$refs.map.clientWidth;
            const height = this.$refs.map.clientHeight;
            const minX = Math.min(...nodes.map(node => node.x)) - 30;
            const maxX = Math.max(...nodes.map(node => node.x)) + 130;
            const minY = Math.min(...nodes.map(node => node.y)) - 30;
            const maxY = Math.max(...nodes.map(node => node.y)) + 30;
            const scale = Math.max(0.1, Math.min(1.5, (width - 100) / (maxX - minX), (height - 90) / (maxY - minY)));
            svg.call(zoomBehavior.transform, zoomIdentity.translate(width / 2, height / 2)
                .scale(scale).translate(-(minX + maxX) / 2, -(minY + maxY) / 2));
        },
    };
}
