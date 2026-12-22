@if(!isset($stockLogs) || $stockLogs->isEmpty())
    <div class="review-empty-state">
        <i class="fas fa-clock-rotate-left" aria-hidden="true"></i>
        <p class="empty-title">Belum ada riwayat perubahan stok.</p>
        <p class="empty-desc">Setiap penyesuaian stok manual maupun pengurangan otomatis dari pembelian akan tercatat di sini.</p>
    </div>
@else
    <div class="stock-logs-table-wrap">
        <table class="stock-logs-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Jenis</th>
                    <th>Perubahan</th>
                    <th>Stok (Sebelum → Sesudah)</th>
                    <th>Aktor</th>
                    <th>Catatan / Referensi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($stockLogs as $log)
                    @php
                        $typeMeta = match($log->type) {
                            'increment' => ['label' => 'Tambah', 'icon' => 'fa-plus', 'class' => 'is-increment'],
                            'decrement' => ['label' => 'Kurangi', 'icon' => 'fa-minus', 'class' => 'is-decrement'],
                            'sale' => ['label' => 'Terjual', 'icon' => 'fa-shopping-bag', 'class' => 'is-sale'],
                            default => ['label' => 'Opname / Set', 'icon' => 'fa-equals', 'class' => 'is-set'],
                        };
                        $beforeLabel = $log->before_qty === null ? '∞' : number_format($log->before_qty, 0, ',', '.');
                        $afterLabel = $log->after_qty === null ? '∞' : number_format($log->after_qty, 0, ',', '.');
                        $deltaDisplay = ($log->after_qty === null && $log->delta === 0)
                            ? '∞'
                            : ($log->delta > 0 ? '+'.$log->delta : (string) $log->delta);
                        $actorLabel = $log->actor?->name ?? ($log->type === 'sale' ? 'Sistem / Pembeli' : 'Sistem');
                    @endphp
                    <tr>
                        <td class="stock-log-time">{{ optional($log->created_at)->format('d M Y, H:i') }}</td>
                        <td>
                            <span class="stock-log-badge {{ $typeMeta['class'] }}">
                                <i class="fas {{ $typeMeta['icon'] }}" aria-hidden="true"></i>
                                {{ $typeMeta['label'] }}
                            </span>
                        </td>
                        <td class="stock-log-delta {{ $typeMeta['class'] }}">{{ $deltaDisplay }}</td>
                        <td class="stock-log-qty">{{ $beforeLabel }} → <strong>{{ $afterLabel }}</strong></td>
                        <td class="stock-log-actor">{{ $actorLabel }}</td>
                        <td class="stock-log-note">
                            {{ $log->reason ?: '-' }}
                            @if($log->reference_id)
                                <span class="stock-log-ref">{{ $log->reference_id }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if($stockLogs->hasPages())
        <div class="stock-logs-pagination">
            {{ $stockLogs->links() }}
        </div>
    @endif
@endif

