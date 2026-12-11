@foreach ($columns as $column)
    <td class="fi-ta-cell">
        <div class="fi-ta-text">
            <span class="fi-ta-text-item fi-size-sm fi-font-semibold">{{ $totals[$column->getName()] ?? '' }}</span>
        </div>
    </td>
@endforeach
