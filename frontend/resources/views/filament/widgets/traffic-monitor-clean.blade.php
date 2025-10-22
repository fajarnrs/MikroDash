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
                    <!-- Router Selection -->
                    <div>
                        <label for="tm-router-selector" class="block text-sm font-medium text-gray-700 mb-2">Router</label>
                        <div class="flex space-x-2">
                            <select id="tm-router-selector" class="flex-1 border border-gray-300 rounded-md px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                <option value="">Loading routers...</option>
                            </select>
                            <button id="tm-reload-btn" type="button" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-2 rounded-md transition-colors" title="Reload Routers">
                                🔄
                            </button>
                        </div>
                    </div>

                    <!-- Interface Selection -->
                    <div>
                        <label for="tm-interface-selector" class="block text-sm font-medium text-gray-700 mb-2">Interface</label>
                        <div class="flex space-x-2">
                            <select id="tm-interface-selector" class="flex-1 border border-gray-300 rounded-md px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                <option value="">Select Router First...</option>
                            </select>
                            <button id="tm-emergency-btn" type="button" class="bg-red-500 hover:bg-red-600 text-white px-3 py-2 rounded-md transition-colors text-xs" title="Emergency Load">
                                🚨
                            </button>
                        </div>
                        <div class="text-xs mt-1">
                            <span class="text-orange-600">⚠️ TROUBLESHOOT:</span> 
                            <span class="text-gray-600">Click the RED</span> 
                            <span class="text-red-600 font-bold">🚨 EMERGENCY LOAD</span> 
                            <span class="text-gray-600">button below if interfaces don't load automatically.</span>
                        </div>
                    </div>

                    <!-- Time Range -->
                    <div>
                        <label for="tm-time-range" class="block text-sm font-medium text-gray-700 mb-2">Time Range</label>
                        <select id="tm-time-range" class="w-full border border-gray-300 rounded-md px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                            <option value="hour" selected>Last 1 Hour</option>
                            <option value="day">Last 1 Day (5-min detail)</option>
                            <option value="week">Last 1 Week</option>
                            <option value="month">Last 1 Month</option>
                        </select>
                    </div>

                    <!-- Controls -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Controls</label>
                        <div class="flex space-x-2">
                            <button id="tm-load-btn" type="button" class="bg-primary-600 hover:bg-primary-700 text-white px-3 py-2 rounded-md text-sm transition-colors">
                                📊 Load
                            </button>
                            <button id="tm-live-btn" type="button" class="bg-green-600 hover:bg-green-700 text-white px-3 py-2 rounded-md text-sm transition-colors">
                                🔴 Live
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Status Bar -->
                <div class="flex items-center justify-between text-sm">
                    <div>
                        <span class="text-gray-600">Status:</span>
                        <span id="tm-status" class="ml-2 text-blue-600">Ready to monitor traffic</span>
                    </div>
                    <div class="flex items-center space-x-4">
                        <div class="flex items-center space-x-1">
                            <div class="w-3 h-3 bg-green-600 rounded-full shadow-sm border border-green-700"></div>
                            <span class="text-green-700 font-medium">Incoming Traffic</span>
                        </div>
                        <div class="flex items-center space-x-1">
                            <div class="w-3 h-3 bg-blue-600 rounded-full shadow-sm border border-blue-700"></div>
                            <span class="text-blue-700 font-medium">Outgoing Traffic</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Chart Container - Cacti Style -->
            <div class="bg-gradient-to-br from-gray-50 to-white border-2 border-gray-200 rounded-lg shadow-lg overflow-hidden">
                <div class="bg-gradient-to-r from-gray-100 to-gray-50 border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-bold text-gray-800">Network Traffic Graph</h3>
                    <p class="text-sm text-gray-600 mt-1">Real-time bandwidth monitoring with historical data</p>
                </div>
                
                <div class="p-6 bg-white">
                    <div class="relative h-96 bg-gradient-to-b from-gray-50 to-white border border-gray-200 rounded-lg overflow-hidden">
                        <canvas id="traffic-chart" class="w-full h-full"></canvas>
                        
                        <!-- Placeholder when no data -->
                        <div id="chart-placeholder" class="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-gray-50 to-gray-100 rounded-lg">
                            <div class="text-center">
                                <div class="text-6xl text-gray-300 mb-4">�</div>
                                <h4 class="text-lg font-semibold text-gray-600 mb-2">Traffic Graph Ready</h4>
                                <p class="text-gray-500 mb-1">Select router and interface to start monitoring</p>
                                <p class="text-sm text-gray-400">Live traffic data will appear here with Cacti-style visualization</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </x-filament::section>

    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    {{-- AGGRESSIVE Cache-busting to force new chart style for all routers --}}
    <script>
        // Force clear any cached Chart.js configurations
        if (window.Chart) {
            Chart.defaults.elements.line.tension = 0.5;
            Chart.defaults.elements.line.fill = true;
        }
    </script>
    <script src="{{ asset('js/traffic-monitor.js') }}?v=FORCE_NEW_{{ date('YmdHis') }}&nocache={{ microtime(true) }}"></script>
    <script>
        // Initialize emergency button
        document.addEventListener('DOMContentLoaded', function() {
            const emergencyBtn = document.getElementById('tm-emergency-btn');
            if (emergencyBtn) {
                emergencyBtn.addEventListener('click', function() {
                    TrafficMonitor.emergencyLoad();
                });
            }
            
            const loadBtn = document.getElementById('tm-load-btn');
            if (loadBtn) {
                loadBtn.addEventListener('click', function() {
                    TrafficMonitor.loadTrafficData();
                });
            }
        });
    </script>
    @endpush
</x-filament-widgets::widget>