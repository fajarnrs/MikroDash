<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Traffic Monitoring (Debug Version)
        </x-slot>
        
        <div id="debug-content" class="space-y-4">
            <!-- Router Selection -->
            <div>
                <label for="debug-router-selector" class="block text-sm font-medium text-gray-700 mb-2">Router</label>
                <select id="debug-router-selector" class="w-full border border-gray-300 rounded-md px-3 py-2">
                    <option value="">Select Router...</option>
                    @foreach($this->getAvailableRouters() as $router)
                        <option value="{{ $router->id }}" data-hostname="{{ $router->hostname }}">
                            {{ $router->hostname }} ({{ $router->host }})
                        </option>
                    @endforeach
                </select>
            </div>
            
            <!-- Interface Selection -->
            <div>
                <label for="debug-interface-selector" class="block text-sm font-medium text-gray-700 mb-2">Interface</label>
                <select id="debug-interface-selector" class="w-full border border-gray-300 rounded-md px-3 py-2" disabled>
                    <option value="">Select Router First...</option>
                </select>
            </div>
            
            <!-- Status -->
            <div id="debug-status" class="text-sm text-gray-600 p-3 bg-gray-50 rounded">
                Select router to start debugging
            </div>
            
            <!-- Debug Log -->
            <div id="debug-log" class="text-xs text-gray-500 p-3 bg-gray-100 rounded max-h-40 overflow-y-auto">
                Debug log will appear here...
            </div>
        </div>
    </x-filament::section>

    @push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Debug widget loaded');
        
        const routerSelector = document.getElementById('debug-router-selector');
        const interfaceSelector = document.getElementById('debug-interface-selector');
        const statusDiv = document.getElementById('debug-status');
        const logDiv = document.getElementById('debug-log');
        
        function log(message) {
            console.log(message);
            const timestamp = new Date().toLocaleTimeString();
            logDiv.innerHTML += `<div>[${timestamp}] ${message}</div>`;
            logDiv.scrollTop = logDiv.scrollHeight;
        }
        
        function updateStatus(message) {
            statusDiv.textContent = message;
            log(`STATUS: ${message}`);
        }
        
        routerSelector.addEventListener('change', async function() {
            const routerId = this.value;
            const hostname = this.options[this.selectedIndex].dataset.hostname;
            
            if (!routerId) {
                interfaceSelector.innerHTML = '<option value="">Select Router First...</option>';
                interfaceSelector.disabled = true;
                updateStatus('Select router to start debugging');
                return;
            }
            
            log(`Selected router: ${hostname} (ID: ${routerId})`);
            updateStatus('Loading interfaces...');
            
            interfaceSelector.innerHTML = '<option value="">Loading...</option>';
            interfaceSelector.disabled = true;
            
            try {
                const url = `/api/traffic/routers/${routerId}/interfaces`;
                log(`Fetching: ${url}`);
                
                const response = await fetch(url);
                log(`Response status: ${response.status} ${response.statusText}`);
                
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                
                const data = await response.json();
                log(`Response data type: ${typeof data}`);
                log(`Has interfaces property: ${data.hasOwnProperty('interfaces')}`);
                log(`Interfaces count: ${data.interfaces ? data.interfaces.length : 'N/A'}`);
                
                const interfaces = data.interfaces || [];
                
                interfaceSelector.innerHTML = '<option value="">Select Interface...</option>';
                
                interfaces.forEach((iface, index) => {
                    if (index < 5) { // Only log first 5 for brevity
                        log(`Interface ${index}: ${JSON.stringify(iface)}`);
                    }
                    
                    const option = document.createElement('option');
                    option.value = iface.name || iface;
                    option.textContent = iface.display_name || iface.name || iface;
                    interfaceSelector.appendChild(option);
                });
                
                interfaceSelector.disabled = false;
                updateStatus(`Loaded ${interfaces.length} interfaces successfully`);
                
            } catch (error) {
                log(`ERROR: ${error.message}`);
                log(`Error stack: ${error.stack}`);
                
                interfaceSelector.innerHTML = '<option value="">Error loading interfaces</option>';
                interfaceSelector.disabled = false;
                updateStatus(`Error: ${error.message}`);
            }
        });
        
        log('Debug widget initialization complete');
    });
    </script>
    @endpush
</x-filament-widgets::widget>