{{ $design['header_title'] }}
{{ $org_name }} | Ref: {{ $ref }}
Generated On: {{ $today_formatted }} (Next {{ $lead_days }} Days Window)

@if($intro !== '')
{{ $intro }}

@endif
@if(!empty($design['show_kpi_summary']))
Summary: {{ $counts['total'] }} Total | {{ $counts['anniversary'] }} Anniversaries | {{ $counts['birthday'] }} Birthdays | {{ $counts['probation'] + $counts['contract'] }} Compliance
@if(count($entity_counts) > 0)
By Entity: @foreach($entity_counts as $entCode => $entCount){{ $entCode }}: {{ $entCount }}@if(!$loop->last) | @endif @endforeach

@endif
@endif
@if(count($sections) === 0)
No employee anniversaries, birthdays, probation reviews, or expiring contracts fall within the next {{ $lead_days }} days.

@else
@foreach($sections as $section)
=== {{ strtoupper($section['title']) }} ({{ $section['total_count'] }}) ===
@foreach($section['items'] as $item)
- {{ $item['employee_name'] }}@if(!empty($design['show_emp_id']) && $item['employee_number'] !== '') (#{{ $item['employee_number'] }})@endif | {{ $item['milestone_detail'] }}@if(!empty($design['show_department']) || !empty($design['show_entity'])) | {{ implode(' ', array_filter([!empty($design['show_department']) ? $item['department'] : '', !empty($design['show_entity']) ? "({$item['legal_entity']})" : ''])) }}@endif | {{ $item['event_date_formatted'] }}@if(!empty($design['show_countdown'])) ({{ $item['when_label'] }})@endif @if(!empty($design['show_profile_link'])) - {{ $item['profile_url'] }}@endif

@endforeach
@if($section['overflow_count'] > 0)
  ... +{{ $section['overflow_count'] }} more event(s). View all in Command Dashboard: {{ $dashboard_url }}
@endif

@endforeach
@endif
{{ $design['cta_label'] }}: {{ $dashboard_url }}
@if(!empty($design['footer_note']))

{{ $design['footer_note'] }}
@endif
@if(!empty($signature_text))

{!! $signature_text !!}
@endif
