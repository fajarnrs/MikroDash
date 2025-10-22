<x-filament-panels::page>
    <div class="space-y-6">
        <!-- Storage Info Header -->
        <x-filament::section>
            <x-slot name="heading">
                Storage: {{ $this->storage->name }}
            </x-slot>
            <x-slot name="description">
                QNAP IP: {{ $this->storage->qnap_ip }} | Share: {{ $this->storage->folder_name }}
            </x-slot>
            
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="text-center">
                    <div class="text-2xl font-bold text-primary-600">{{ number_format($this->stats['backup_count'] ?? 0) }}</div>
                    <div class="text-sm text-gray-500">Total Files</div>
                </div>
                <div class="text-center">
                    <div class="text-2xl font-bold text-primary-600">{{ app(\App\Services\BackupFileService::class)->formatBytes($this->stats['total_size'] ?? 0) }}</div>
                    <div class="text-sm text-gray-500">Total Size</div>
                </div>
                <div class="text-center">
                    @if(app(\App\Services\BackupFileService::class)->isStorageMounted($this->storage))
                        <div class="text-2xl font-bold text-success-600">✓ Mounted</div>
                    @else
                        <div class="text-2xl font-bold text-danger-600">✗ Not Mounted</div>
                    @endif
                    <div class="text-sm text-gray-500">Mount Status</div>
                </div>
                <div class="text-center">
                    <div class="text-2xl font-bold text-primary-600">{{ \Carbon\Carbon::parse($this->stats['last_backup'] ?? now())->format('M j') }}</div>
                    <div class="text-sm text-gray-500">Last Backup</div>
                </div>
            </div>
        </x-filament::section>

        <!-- Breadcrumb Navigation -->
        @if(count($this->breadcrumbs) > 0)
            <nav class="flex items-center space-x-2 text-sm" aria-label="Breadcrumb">
                @foreach($this->breadcrumbs as $index => $breadcrumb)
                    @if($index > 0)
                        <svg class="h-4 w-4 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                        </svg>
                    @endif
                    @if($index === count($this->breadcrumbs) - 1)
                        <span class="text-gray-500 font-medium">{{ $breadcrumb['label'] }}</span>
                    @else
                        <a href="{{ $breadcrumb['url'] }}" class="text-primary-600 hover:text-primary-700 font-medium hover:underline">
                            {{ $breadcrumb['label'] }}
                        </a>
                    @endif
                @endforeach
            </nav>
        @endif

        <!-- File/Folder Listing -->
        <x-filament::section>
            <x-slot name="heading">
                @if(empty($this->currentPath))
                    Contents
                @else
                    Contents of: {{ $this->currentPath }}
                @endif
            </x-slot>

            @if(empty($this->items))
                <div class="text-center py-12">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-5L12 5H5a2 2 0 00-2 2z" />
                    </svg>
                    <h3 class="mt-2 text-sm font-medium text-gray-900">No files or folders</h3>
                    <p class="mt-1 text-sm text-gray-500">This directory is empty.</p>
                </div>
            @else
                <div class="space-y-2">
                    @foreach($this->items as $item)
                        <div class="flex items-center justify-between p-4 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <div class="flex items-center space-x-4">
                                <div class="flex-shrink-0">
                                    @if($item['type'] === 'directory')
                                        <svg class="h-8 w-8 text-blue-500" fill="currentColor" viewBox="0 0 20 20">
                                            <path d="M2 6a2 2 0 012-2h5l2 2h5a2 2 0 012 2v6a2 2 0 01-2 2H4a2 2 0 01-2-2V6z"></path>
                                        </svg>
                                    @else
                                        <svg class="h-8 w-8 text-gray-500" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"></path>
                                        </svg>
                                    @endif
                                </div>
                                <div class="flex-1">
                                    @if($item['type'] === 'directory')
                                        <a href="{{ route('filament.admin.resources.backup-files.browse', ['storage' => $this->storage->id]) }}?path={{ urlencode($item['relative_path']) }}" 
                                           class="text-blue-600 hover:text-blue-800 font-medium hover:underline">
                                            {{ $item['name'] }}
                                        </a>
                                    @else
                                        <span class="font-medium text-gray-900 dark:text-gray-100">{{ $item['name'] }}</span>
                                    @endif
                                    <div class="text-sm text-gray-500">
                                        Size: {{ app(\App\Services\BackupFileService::class)->formatBytes($item['size']) }}
                                        @if($item['modified_at'])
                                            | Modified: {{ $item['modified_at']->format('M j, Y H:i') }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                            
                            <div class="flex items-center space-x-2">
                                @if($item['type'] === 'file')
                                    <x-filament::button
                                        color="info"
                                        size="xs"
                                        onclick="alert('Preview functionality coming soon')"
                                    >
                                        Preview
                                    </x-filament::button>
                                    
                                    <x-filament::button
                                        color="success"
                                        size="xs"
                                        tag="a"
                                        href="{{ route('backup.download', ['storage' => $this->storage->id, 'path' => base64_encode($item['relative_path'])]) }}"
                                    >
                                        Download
                                    </x-filament::button>
                                @endif
                                
                                <!-- Delete button for both files and folders, except parent directory (..) -->
                                @if($item['name'] !== '..')
                                    <x-filament::button
                                        color="danger"
                                        size="xs"
                                        onclick="deleteItem('{{ base64_encode($item['relative_path']) }}', '{{ addslashes($item['name']) }}', '{{ $item['type'] }}')"
                                    >
                                        Delete
                                    </x-filament::button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    </div>

    <script>
        function deleteItem(encodedPath, itemName, itemType) {
            const itemTypeText = itemType === 'directory' ? 'folder' : 'file';
            const confirmMessage = itemType === 'directory' 
                ? `Are you sure you want to delete the folder "${itemName}" and all its contents? This action cannot be undone.`
                : `Are you sure you want to delete the file "${itemName}"?`;
                
            if (confirm(confirmMessage)) {
                fetch(`{{ route('filament.admin.resources.backup-files.delete', ['storage' => $this->storage->id]) }}`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ path: encodedPath })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Show success notification
                        window.location.reload(); // Refresh the page to update file list
                    } else {
                        alert('Error deleting ' + itemTypeText + ': ' + (data.error || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error deleting ' + itemTypeText + ': ' + error.message);
                });
            }
        }
    </script>
</x-filament-panels::page>