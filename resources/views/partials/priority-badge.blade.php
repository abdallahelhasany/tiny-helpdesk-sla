@php $map = ['urgent' => 'danger', 'high' => 'warn', 'normal' => 'brand', 'low' => '']; @endphp
<span class="badge {{ $map[$priority] ?? '' }}">{{ ucfirst($priority) }}</span>
