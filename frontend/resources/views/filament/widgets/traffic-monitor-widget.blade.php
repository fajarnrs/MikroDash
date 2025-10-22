<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            <div class="flex items-center space-x-2">
                <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                </svg>
                <span>Traffic Monitoring</span>
                <span class="text-xs text-gray-500">(Real-time with History)</span>
            </div>
        </x-slot>
        <x-slot name="description">
            Real-time traffic monitoring dengan data history yang tersimpan hingga 30 hari
        </x-slot>
        
        <!-- Main Content Container -->
        <div id="traffic-monitor-content" class="space-y-6">
            <!-- Controls Section -->
            <div class="bg-gray-50 p-4 rounded-lg border">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
                    <div>
                        <label for="tm-router-selector" class="block text-sm font-medium text-gray-700 mb-2">Router</label>
                        <select id="tm-router-selector" class="w-full border border-gray-300 rounded-md px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                            <option value="">Select Router...</option>
                            @foreach($this->getAvailableRouters() as $router)
                                <option value="{{ $router->id }}" data-hostname="{{ $router->hostname }}" data-host="{{ $router->host }}">
                                    {{ $router->hostname }} ({{ $router->host }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    
                    <div>
                        <label for="tm-interface-selector" class="block text-sm font-medium text-gray-700 mb-2">Interface</label>
                        <select id="tm-interface-selector" class="w-full border border-gray-300 rounded-md px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent" disabled>
                            <option value="">Select Router First...</option>
                        </select>
                    </div>
                    
                    <div>
                        <label for="tm-time-range" class="block text-sm font-medium text-gray-700 mb-2">Time Range</label>
                        <select id="tm-time-range" class="w-full border border-gray-300 rounded-md px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                            <option value="1">Last 1 Hour (5-min detail)</option>
                            <option value="6">Last 6 Hours (5-min detail)</option>
                            <option value="24" selected>Last 1 Day (5-min detail)</option>
                            <option value="168">Last 7 Days (hourly average)</option>
                            <option value="720">Last 30 Days (daily average)</option>
                        </select>
                    </div>
                    
                    <div class="flex items-end">
                        <button id="tm-load-graph-btn" class="w-full bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded transition-colors disabled:bg-gray-300" disabled>
                            📊 Load Graph
                        </button>
                    </div>
                </div>
                
                <!-- Status and Controls Row -->
                <div class="flex justify-between items-center">
                    <div id="tm-status" class="text-sm text-gray-600">
                        Select router and interface to start monitoring
                    </div>
                    <div class="flex space-x-2">
                        <button id="tm-refresh-btn" class="bg-blue-500 hover:bg-blue-700 text-white text-sm px-3 py-1 rounded transition-colors disabled:bg-gray-300" disabled>
                            🔄 Refresh Now
                        </button>
                        <button id="tm-auto-refresh-btn" class="bg-yellow-500 hover:bg-yellow-700 text-white text-sm px-3 py-1 rounded transition-colors" data-auto="false">
                            ⏱️ Live Mode (OFF)
                        </button>
                    </div>
                </div>
                </div>
            </div>
            
            <!-- Graph Container -->
            <div id="tm-graph-container" class="hidden">
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h4 class="text-lg font-semibold text-gray-800">Traffic Graph</h4>
                        <div class="text-sm text-gray-500" id="tm-graph-title">
                            Select interface to view traffic
                        </div>
                    </div>
                    <div class="w-full" style="height: 400px; position: relative;">
                        <canvas id="traffic-chart" style="display: block; width: 100%; height: 100%;"></canvas>
                    </div>
                    <!-- Custom Legend -->
                    <div class="flex justify-center items-center mt-4 pt-3 border-t border-gray-100">
                        <div class="flex items-center space-x-6 text-sm">
                            <div class="flex items-center">
                                <div class="w-4 h-0.5 bg-blue-500 mr-2"></div>
                                <span class="text-gray-600">RX (Download)</span>
                            </div>
                            <div class="flex items-center">
                                <div class="w-4 h-0.5 bg-green-500 mr-2"></div>
                                <span class="text-gray-600">TX (Upload)</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Current Stats - Moved below graph -->
            <div id="tm-current-stats" class="hidden">
                <div class="bg-white border border-gray-200 rounded-lg p-4 mt-4">
                    <h4 class="text-lg font-semibold text-gray-800 mb-4">Current Traffic Statistics</h4>
                    <!-- Vertical layout instead of horizontal grid -->
                    <div class="space-y-3">
                        <!-- RX Section -->
                        <div class="flex items-center justify-between bg-blue-50 p-3 rounded-lg">
                            <div>
                                <div class="text-sm text-blue-600 font-medium">RX (Download)</div>
                                <div id="tm-rx-rate" class="text-lg font-bold text-blue-800">-- Kbps</div>
                                <div id="tm-rx-total" class="text-xs text-blue-600">Total: -- MB</div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm text-blue-600 font-medium">RX Packets</div>
                                <div id="tm-rx-packets" class="text-lg font-bold text-blue-800">--</div>
                            </div>
                        </div>
                        <!-- TX Section -->
                        <div class="flex items-center justify-between bg-green-50 p-3 rounded-lg">
                            <div>
                                <div class="text-sm text-green-600 font-medium">TX (Upload)</div>
                                <div id="tm-tx-rate" class="text-lg font-bold text-green-800">-- Kbps</div>
                                <div id="tm-tx-total" class="text-xs text-green-600">Total: -- MB</div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm text-green-600 font-medium">TX Packets</div>
                                <div id="tm-tx-packets" class="text-lg font-bold text-green-800">--</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Placeholder -->
            <div id="tm-placeholder" class="text-center py-16 border-2 border-dashed border-gray-300 rounded-lg">
                <svg class="mx-auto h-16 w-16 text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                </svg>
                <p class="text-lg text-gray-600 mb-2">Traffic graph will appear here</p>
                <p class="text-sm text-gray-500">Select router and interface to start monitoring</p>
            </div>
            
            <!-- Loading State -->
            <div id="tm-loading" class="hidden text-center py-8">
                <div class="inline-flex items-center space-x-2">
                    <svg class="animate-spin h-5 w-5 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="text-gray-600">Loading traffic data...</span>
                </div>
            </div>
        </div>
        
        <!-- Include Chart.js -->
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.js"></script>
        
        <style>
            /* Ensure chart container has proper layout */
            #tm-traffic-chart {
                display: block !important;
            }
            
            /* Custom legend styling */
            .custom-legend {
                border-top: 1px solid #f3f4f6;
                padding-top: 12px;
                margin-top: 16px;
            }
        </style>
        
        <script>
        let currentRouter = null;
        let currentInterface = null;
        let trafficChart = null;
        let autoRefreshInterval = null;
        let isAutoRefresh = false;
        
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOM loaded, checking Chart.js availability...');
            if (typeof Chart === 'undefined') {
                console.error('Chart.js not loaded!');
            } else {
                console.log('Chart.js loaded successfully, version:', Chart.version);
            }
            setupEventListeners();
        });
        
        function setupEventListeners() {
            const routerSelector = document.getElementById('tm-router-selector');
            const interfaceSelector = document.getElementById('tm-interface-selector');
            const loadGraphBtn = document.getElementById('tm-load-graph-btn');
            const refreshBtn = document.getElementById('tm-refresh-btn');
            const autoRefreshBtn = document.getElementById('tm-auto-refresh-btn');
            
            if (routerSelector) {
                routerSelector.addEventListener('change', function() {
                    const routerId = this.value;
                    const selectedOption = this.selectedOptions[0];
                    
                    if (routerId && selectedOption) {
                        currentRouter = {
                            id: routerId,
                            hostname: selectedOption.dataset.hostname,
                            host: selectedOption.dataset.host
                        };
                        loadInterfaces(routerId);
                    } else {
                        currentRouter = null;
                        resetInterface();
                    }
                });
            }
            
            if (interfaceSelector) {
                interfaceSelector.addEventListener('change', function() {
                    const interfaceName = this.value;
                    if (interfaceName && currentRouter) {
                        currentInterface = interfaceName;
                        enableControls(true);
                        updateStatus(`Ready to monitor ${interfaceName} on ${currentRouter.hostname}`);
                    } else {
                        currentInterface = null;
                        enableControls(false);
                        updateStatus('Select interface to continue');
                    }
                });
            }
            
            if (loadGraphBtn) loadGraphBtn.addEventListener('click', loadTrafficGraph);
            if (refreshBtn) refreshBtn.addEventListener('click', refreshTrafficGraph);
            if (autoRefreshBtn) autoRefreshBtn.addEventListener('click', toggleAutoRefresh);
        }
        
        async function loadInterfaces(routerId) {
            showLoading(true);
            updateStatus('Loading interfaces...');
            
            try {
                const response = await fetch(`/api/traffic/routers/${routerId}/interfaces`);
                const interfaces = await response.json();
                
                const interfaceSelector = document.getElementById('tm-interface-selector');
                
                if (interfaceSelector) {
                    interfaceSelector.innerHTML = '<option value="">Select Interface...</option>';
                    interfaceSelector.disabled = false;
                    
                    interfaces.forEach(iface => {
                        const option = document.createElement('option');
                        option.value = iface.name || iface;
                        option.textContent = iface.display_name || iface.name || iface;
                        interfaceSelector.appendChild(option);
                    });
                    
                    updateStatus(`Found ${interfaces.length} interfaces with traffic data`);
                }
                
            } catch (error) {
                console.error('Failed to load interfaces:', error);
                
                // More detailed error handling
                let errorMessage = 'Failed to load interfaces';
                
                if (error.message) {
                    if (error.message.includes('DOCTYPE')) {
                        errorMessage = 'Backend API service unavailable. Please check if Go API server is running.';
                    } else if (error.message.includes('NetworkError') || error.message.includes('fetch')) {
                        errorMessage = 'Network connection error. Please check your connection and try again.';
                    } else if (error.message.includes('invalid user name or password')) {
                        errorMessage = 'Router authentication failed. Using fallback data from database.';
                    } else {
                        errorMessage = 'Failed to load interfaces: ' + error.message;
                    }
                }
                
                updateStatus(errorMessage + ' - Trying fallback method...');
                
                // Try fallback: load any available interface from traffic data
                setTimeout(() => {
                    loadFallbackInterfaces(routerId);
                }, 1000);
                
            } finally {
                showLoading(false);
            }
        }
        
        async function loadFallbackInterfaces(routerId) {
            try {
                // Try to get historical traffic data which should contain interface names
                const response = await fetch(`/api/traffic/data?router_id=${routerId}&hours=1`);
                const data = await response.json();
                
                if (data.success && data.data && data.data.length > 0) {
                    // Extract unique interface names from historical data
                    const interfaces = [...new Set(data.data.map(item => item.interface_name || 'unknown'))];
                    
                    const interfaceSelector = document.getElementById('tm-interface-selector');
                    if (interfaceSelector && interfaces.length > 0) {
                        interfaceSelector.innerHTML = '<option value="">Select Interface...</option>';
                        
                        interfaces.forEach(ifaceName => {
                            if (ifaceName && ifaceName !== 'unknown') {
                                const option = document.createElement('option');
                                option.value = ifaceName;
                                option.textContent = ifaceName + ' (from history)';
                                interfaceSelector.appendChild(option);
                            }
                        });
                        
                        interfaceSelector.disabled = false;
                        updateStatus(`Loaded ${interfaces.length} interfaces from historical data`);
                    } else {
                        updateStatus('No interface data available for this router');
                    }
                } else {
                    updateStatus('No traffic data available for this router');
                }
            } catch (fallbackError) {
                console.error('Fallback interface loading failed:', fallbackError);
                updateStatus('Could not load interface data. Please check router configuration.');
            }
        }
        
        function resetInterface() {
            const interfaceSelector = document.getElementById('tm-interface-selector');
            if (interfaceSelector) {
                interfaceSelector.innerHTML = '<option value="">Select Router First...</option>';
                interfaceSelector.disabled = true;
            }
            currentInterface = null;
            enableControls(false);
            hideGraph();
        }
        
        async function loadTrafficGraph() {
            if (!currentRouter || !currentInterface) {
                updateStatus('Please select router and interface first');
                return;
            }
            
            showLoading(true);
            updateStatus('Loading traffic data...');
            
            try {
                const timeRange = document.getElementById('tm-time-range').value;
                const response = await fetch(`/api/traffic/data?router_id=${currentRouter.id}&interface=${encodeURIComponent(currentInterface)}&hours=${timeRange}`);
                const data = await response.json();
                
                console.log('API Response:', data);
                
                if (data.error) {
                    throw new Error(data.error);
                }
                
                if (!data.history || data.history.length === 0) {
                    throw new Error(`No traffic data found for interface: ${currentInterface}`);
                }
                
                displayTrafficGraph(data);
                showCurrentStats(data.latest || data.current);
                updateStatus(`Displaying ${timeRange} hours of traffic data for ${currentInterface} (${data.count} records)`);
                
                console.log(`Loaded ${data.count} traffic records for ${currentInterface}`);
                
            } catch (error) {
                console.error('Failed to load traffic data:', error);
                updateStatus('Failed to load traffic data: ' + error.message);
            } finally {
                showLoading(false);
            }
        }
        
        function refreshTrafficGraph() {
            if (currentRouter && currentInterface) {
                loadTrafficGraph();
            }
        }
        
        function toggleAutoRefresh() {
            const btn = document.getElementById('tm-auto-refresh-btn');
            isAutoRefresh = !isAutoRefresh;
            
            if (isAutoRefresh) {
                btn.textContent = '🔴 Live Mode (ON)';
                btn.className = btn.className.replace('bg-yellow-500 hover:bg-yellow-700', 'bg-green-500 hover:bg-green-700');
                autoRefreshInterval = setInterval(refreshTrafficGraph, 30000); // Refresh every 30 seconds for live mode
                updateStatus('🔴 Live mode enabled (refreshing every 30 seconds)');
            } else {
                btn.textContent = '⏱️ Live Mode (OFF)';
                btn.className = btn.className.replace('bg-green-500 hover:bg-green-700', 'bg-yellow-500 hover:bg-yellow-700');
                if (autoRefreshInterval) {
                    clearInterval(autoRefreshInterval);
                    autoRefreshInterval = null;
                }
                updateStatus('Live mode disabled - showing historical data only');
            }
        }
        
        function displayTrafficGraph(data) {
            console.log('=== displayTrafficGraph START ===');
            console.log('Input data:', data);
            console.log('History data length:', data.history ? data.history.length : 'undefined');
            
            const ctx = document.getElementById('traffic-chart');
            if (!ctx) {
                console.error('Canvas element not found!');
                return;
            }
            console.log('Canvas element found:', ctx);
            
            // Destroy existing chart
            if (trafficChart) {
                trafficChart.destroy();
                console.log('Existing chart destroyed');
            }
            
            if (!data.history || data.history.length === 0) {
                console.error('No history data to display');
                return;
            }
            
            const labels = data.history.map(item => {
                const date = new Date(item.recorded_at);
                return date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
            });
            const rxData = data.history.map(item => Math.round(item.rx_rate / 1000)); // Convert to Kbps
            const txData = data.history.map(item => Math.round(item.tx_rate / 1000)); // Convert to Kbps
            
            console.log('Chart data processed:');
            console.log('- Labels count:', labels.length);
            console.log('- RX data count:', rxData.length);
            console.log('- TX data count:', txData.length);
            console.log('- Sample labels:', labels.slice(0, 3));
            console.log('- Sample RX data:', rxData.slice(0, 3));
            console.log('- Sample TX data:', txData.slice(0, 3));
            console.log('- RX range:', Math.min(...rxData), 'to', Math.max(...rxData));
            console.log('- TX range:', Math.min(...txData), 'to', Math.max(...txData));
            
            // Show graph container and hide placeholder
            document.getElementById('tm-graph-container').classList.remove('hidden');
            document.getElementById('tm-placeholder').classList.add('hidden');
            document.getElementById('tm-current-stats').classList.remove('hidden');
            console.log('Container visibility updated');
            
            try {
                // Destroy existing chart if it exists
                if (trafficChart) {
                    trafficChart.destroy();
                    console.log('Previous chart destroyed');
                }
                
                trafficChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'RX (Download)',
                        data: rxData,
                        borderColor: 'rgb(59, 130, 246)',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderWidth: 2,
                        fill: true
                    }, {
                        label: 'TX (Upload)',
                        data: txData,
                        borderColor: 'rgb(34, 197, 94)',
                        backgroundColor: 'rgba(34, 197, 94, 0.1)',
                        borderWidth: 2,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        intersect: false,
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Speed (Kbps)'
                            },
                            grid: {
                                display: true,
                                color: 'rgba(0, 0, 0, 0.1)'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Time'
                            },
                            grid: {
                                display: true,
                                color: 'rgba(0, 0, 0, 0.1)'
                            }
                        }
                    },
                    plugins: {
                        title: {
                            display: true,
                            text: `Traffic Graph - ${currentInterface} on ${currentRouter.hostname}`,
                            font: {
                                size: 16
                            },
                            position: 'top'
                        },
                        legend: {
                            display: false  // Disable Chart.js legend, use custom HTML legend instead
                        }
                    },
                    layout: {
                        padding: {
                            bottom: 30
                        }
                    }
                }
            });
            
            console.log('Chart.js instance created successfully');
            console.log('Using custom HTML legend at bottom');
            console.log('Chart object:', trafficChart);
            
            showGraph();
            console.log('=== displayTrafficGraph END ===');
            
        } catch (error) {
            console.error('Error creating Chart.js:', error);
            console.error('Error stack:', error.stack);
        }
        }
        
        function showCurrentStats(latest) {
            if (!latest) return;
            
            document.getElementById('tm-rx-rate').textContent = formatRate(latest.rx_rate);
            document.getElementById('tm-tx-rate').textContent = formatRate(latest.tx_rate);
            document.getElementById('tm-rx-total').textContent = `Total: ${formatBytes(latest.rx_bytes)}`;
            document.getElementById('tm-tx-total').textContent = `Total: ${formatBytes(latest.tx_bytes)}`;
            document.getElementById('tm-rx-packets').textContent = formatNumber(latest.rx_packets);
            document.getElementById('tm-tx-packets').textContent = formatNumber(latest.tx_packets);
            
            document.getElementById('tm-current-stats').classList.remove('hidden');
        }
        
        function showGraph() {
            document.getElementById('tm-placeholder').classList.add('hidden');
            document.getElementById('tm-graph-container').classList.remove('hidden');
        }
        
        function hideGraph() {
            document.getElementById('tm-placeholder').classList.remove('hidden');
            document.getElementById('tm-graph-container').classList.add('hidden');
            document.getElementById('tm-current-stats').classList.add('hidden');
        }
        
        function showLoading(show) {
            const loading = document.getElementById('tm-loading');
            const placeholder = document.getElementById('tm-placeholder');
            const graphContainer = document.getElementById('tm-graph-container');
            
            if (show) {
                loading.classList.remove('hidden');
                placeholder.classList.add('hidden');
                graphContainer.classList.add('hidden');
            } else {
                loading.classList.add('hidden');
                if (!currentInterface) {
                    placeholder.classList.remove('hidden');
                }
            }
        }
        
        function enableControls(enable) {
            document.getElementById('tm-load-graph-btn').disabled = !enable;
            document.getElementById('tm-refresh-btn').disabled = !enable;
        }
        
        function updateStatus(message) {
            document.getElementById('tm-status').textContent = message;
        }
        
        function formatBytes(bytes) {
            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
            let size = bytes;
            let unitIndex = 0;
            
            while (size >= 1024 && unitIndex < units.length - 1) {
                size /= 1024;
                unitIndex++;
            }
            
            return `${size.toFixed(2)} ${units[unitIndex]}`;
        }
        
        function formatRate(bps) {
            const units = ['bps', 'Kbps', 'Mbps', 'Gbps'];
            let rate = bps;
            let unitIndex = 0;
            
            while (rate >= 1000 && unitIndex < units.length - 1) {
                rate /= 1000;
                unitIndex++;
            }
            
            return `${rate.toFixed(2)} ${units[unitIndex]}`;
        }
        
        function formatNumber(num) {
            return new Intl.NumberFormat().format(num);
        }
        </script>
    </x-filament::section>
</x-filament-widgets::widget>