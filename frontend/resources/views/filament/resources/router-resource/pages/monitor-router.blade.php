<x-filament::page>
  <div class="space-y-6">
    <div class="text-xl font-semibold">Monitoring Router: {{ $router->hostname }} ({{ $router->host }})</div>
    
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <x-filament::card>
        <div class="font-medium mb-2">Health & Resource</div>
        <div>CPU: <span id="cpu">-</span>%</div>
        <div>Mem Used: <span id="mem">-</span>%</div>
        <div>Uptime: <span id="uptime">-</span></div>
        <div>Temp: <span id="temp">-</span></div>
        <div>Voltage: <span id="volt">-</span></div>
      </x-filament::card>
      
      <x-filament::card>
        <div class="font-medium mb-2">Live Traffic Monitor</div>
        <div class="mb-3">
          <label class="block text-sm font-medium mb-1">Select Interface:</label>
          <select id="interface-selector" class="w-full border rounded px-2 py-1 bg-white" onchange="selectInterface()">
            <option value="">Choose interface...</option>
          </select>
        </div>
        <div id="traffic-display">
          <div>Rx: <span id="traffic-rx">-</span></div>
          <div>Tx: <span id="traffic-tx">-</span></div>
          <div class="text-xs text-gray-500 mt-1">Auto-refresh every 2 seconds</div>
        </div>
      </x-filament::card>
      
      <x-filament::card>
        <div class="font-medium mb-2">Status</div>
        <div>Current: <span class="inline-flex items-center px-2 py-1 rounded text-white"
             id="status-badge" style="background:#6b7280;">{{ $router->status }}</span></div>
        <div class="text-sm text-gray-500">Last ping: {{ $router->last_ping_at?->diffForHumans() ?? '-' }}</div>
      </x-filament::card>
    </div>
    
    <x-filament::card>
      <div class="font-medium mb-3">Active Interfaces</div>
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead>
            <tr class="border-b">
              <th class="text-left py-2 pr-4">Name</th>
              <th class="text-left py-2 pr-4">Type</th>
              <th class="text-left py-2 pr-4">Status</th>
              <th class="text-left py-2 pr-4">Action</th>
            </tr>
          </thead>
          <tbody id="iface-body"></tbody>
        </table>
      </div>
    </x-filament::card>
  </div>

  <script>
    const goBase = "{{ config('services.go.base') }}";
    const rid = "{{ $router->id }}";
    let selectedInterface = '';
    let trafficInterval = null;
    let interfaces = [];

    function setBadge(status) {
      const el = document.getElementById('status-badge');
      el.textContent = status ?? 'UNKNOWN';
      el.style.background = status === 'UP' ? '#16a34a' : (status === 'DOWN' ? '#dc2626' : '#6b7280');
    }

    function formatBytes(bytes) {
      if (bytes === 0) return '0 bps';
      const k = 1024;
      const sizes = ['bps', 'Kbps', 'Mbps', 'Gbps'];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    setBadge("{{ $router->status }}");

    async function loadOverview() {
      try {
        console.log('Fetching from:', `${goBase}/routers/${rid}/overview`); // Debug URL
        const r = await fetch(`${goBase}/routers/${rid}/overview`);
        const j = await r.json();
        console.log('Overview data:', j); // Debug log
        
        // Fix property names to match Go API response
        document.getElementById('cpu').textContent = j.resource?.cpu_pct ?? '-';
        document.getElementById('mem').textContent = j.resource?.mem_used_pct ?? '-';
        document.getElementById('uptime').textContent = j.resource?.Uptime ?? '-';
        document.getElementById('temp').textContent = j.health?.TemperatureC ? j.health.TemperatureC + '°C' : '-';
        document.getElementById('volt').textContent = j.health?.VoltageV ? j.health.VoltageV + 'V' : '-';
      } catch(e) {
        console.error('Failed to load overview:', e);
      }
    }

    async function loadInterfaces() {
      try {
        const r = await fetch(`${goBase}/routers/${rid}/interfaces`);
        const j = await r.json();
        console.log('Interfaces data:', j); // Debug log
        
        interfaces = j.active || [];
        
        // Update interface selector
        const selector = document.getElementById('interface-selector');
        selector.innerHTML = '<option value="">Choose interface...</option>';
        interfaces.forEach(ifc => {
          const option = document.createElement('option');
          option.value = ifc.Name; // Use capital N
          option.textContent = `${ifc.Name} (${ifc.Type || 'unknown'})`;
          selector.appendChild(option);
        });

        // Update interface table
        const tbody = document.getElementById('iface-body'); 
        tbody.innerHTML = '';
        interfaces.forEach(ifc => {
          const tr = document.createElement('tr'); 
          tr.className = 'border-b hover:bg-gray-50';
          tr.innerHTML = `
            <td class="py-2 pr-4 font-medium">${ifc.Name}</td>
            <td class="py-2 pr-4">${ifc.Type ?? '-'}</td>
            <td class="py-2 pr-4">
              <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium ${ifc.Running ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}">
                ${ifc.Running ? '● Running' : '○ Stopped'}
              </span>
            </td>
            <td class="py-2 pr-4">
              <button class="px-3 py-1 bg-blue-600 text-white rounded text-xs hover:bg-blue-700 transition-colors"
                onclick="selectInterfaceFromTable('${ifc.Name}')">Monitor Traffic</button>
            </td>`;
          tbody.appendChild(tr);
        });
      } catch(e) {
        console.error('Failed to load interfaces:', e);
      }
    }

    async function loadTraffic() {
      if (!selectedInterface) return;
      
      try {
        const r = await fetch(`${goBase}/routers/${rid}/if/${encodeURIComponent(selectedInterface)}/traffic`);
        const j = await r.json();
        console.log('Traffic data:', j); // Debug log
        
        // Use capital property names from Go API
        document.getElementById('traffic-rx').textContent = formatBytes(j.RxBps || 0);
        document.getElementById('traffic-tx').textContent = formatBytes(j.TxBps || 0);
      } catch(e) {
        console.error('Failed to load traffic:', e);
        document.getElementById('traffic-rx').textContent = 'Error';
        document.getElementById('traffic-tx').textContent = 'Error';
      }
    }

    function selectInterface() {
      const selector = document.getElementById('interface-selector');
      selectedInterface = selector.value;
      
      if (trafficInterval) {
        clearInterval(trafficInterval);
        trafficInterval = null;
      }

      if (selectedInterface) {
        loadTraffic(); // Load immediately
        trafficInterval = setInterval(loadTraffic, 2000); // Then every 2 seconds
      } else {
        document.getElementById('traffic-rx').textContent = '-';
        document.getElementById('traffic-tx').textContent = '-';
      }
    }

    function selectInterfaceFromTable(interfaceName) {
      document.getElementById('interface-selector').value = interfaceName;
      selectInterface();
      // Scroll to traffic monitor
      document.querySelector('[id="traffic-display"]').parentElement.scrollIntoView({
        behavior: 'smooth',
        block: 'center'
      });
    }

    // Initialize
    loadOverview(); 
    loadInterfaces();
    
    // Set up intervals
    setInterval(loadOverview, 5000);
    setInterval(loadInterfaces, 15000);

    // Cleanup on page unload
    window.addEventListener('beforeunload', function() {
      if (trafficInterval) {
        clearInterval(trafficInterval);
      }
    });
  </script>
</x-filament::page>
