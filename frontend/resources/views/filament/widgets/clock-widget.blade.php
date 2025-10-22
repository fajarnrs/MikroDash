<x-filament-widgets::widget>
    <x-filament::section>
        <div class="text-center p-4">
            <div class="text-3xl font-bold text-primary-600 font-mono" id="current-time">
                {{ now()->format('H:i:s') }}
            </div>
            <div class="text-sm text-gray-500 mt-1">
                WIB
            </div>
            <div class="text-sm text-gray-600 mt-1">
                {{ now()->format('D, M d, Y') }}
            </div>
        </div>

        <script>
            // Update clock every second for smooth real-time display
            function updateClock() {
                const now = new Date();
                const options = {
                    timeZone: 'Asia/Jakarta',
                    hour12: false,
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit'
                };
                
                const timeString = now.toLocaleTimeString('en-US', options);
                const timeElement = document.getElementById('current-time');
                
                if (timeElement) {
                    timeElement.textContent = timeString;
                }
            }

            // Update immediately and then every second
            updateClock();
            setInterval(updateClock, 1000);
            
            // Clean up interval on page unload
            window.addEventListener('beforeunload', function() {
                // Intervals are automatically cleared when page unloads
            });
        </script>
    </x-filament::section>
</x-filament-widgets::widget>