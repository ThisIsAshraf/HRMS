@php
    $subChildren = array_values(array_filter(
        $childrenByManager[$parent['id']] ?? [],
        static fn (array $c): bool => ! in_array((int) $c['id'], $visited, true)
    ));
    $safeDepth = (int) ($depth ?? 2);
@endphp

@if(count($subChildren) > 0 && $safeDepth <= 10)
    @php
        $subCols = min(4, count($subChildren));
        $subWidth = round(100 / max(1, $subCols), 2);
        $isDarkTpl = ($tpl === 'corporate_banner');
        $boxBg = $isDarkTpl ? $deepTone : ($tpl === 'executive_pill' ? '#f8fafc' : '#f1f5f9');
        $boxBorder = $isDarkTpl ? 'rgba(255,255,255,0.45)' : '#cbd5e1';
        $labelColor = $isDarkTpl ? '#f8fafc' : '#334155';
        $stripeColor = $isDarkTpl ? '#ffffff' : ($parentBranchColor ?: $accentColor);
    @endphp

    <div style="margin: 4px 0 6px {{ min(24, ($safeDepth - 1) * 10) }}px; padding: 6px 8px; background-color: {{ $boxBg }}; border: 1px solid {{ $boxBorder }}; border-left: 3px solid {{ $stripeColor }}; border-radius: 6px; page-break-inside: auto;">
        <div style="font-size: 7.5px; font-weight: bold; color: {{ $labelColor }}; margin-bottom: 4px; letter-spacing: 0.2px;">
            &#8627; {{ $parent['full_name'] }} — {{ count($subChildren) }} Direct {{ count($subChildren) === 1 ? 'Report' : 'Reports' }}
        </div>

        <table style="width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 5px 5px;">
            @foreach(array_chunk($subChildren, $subCols) as $subChunk)
                <tr>
                    @foreach($subChunk as $scIdx => $subChild)
                        @php
                            $scSubKids = array_values(array_filter(
                                $childrenByManager[$subChild['id']] ?? [],
                                static fn (array $gc): bool => ! in_array((int) $gc['id'], array_merge($visited, [(int) $subChild['id']]), true)
                            ));
                            $scAccent = $tpl === 'horizontal_pill'
                                ? $branchColors[($safeDepth + $scIdx) % count($branchColors)]
                                : $accentColor;
                            $cardBg = $isDarkTpl ? $accentColor : '#ffffff';
                            $cardBorder = $isDarkTpl ? '#ffffff' : '#cbd5e1';
                            $nameColor = $isDarkTpl ? '#ffffff' : ($tpl === 'horizontal_pill' ? $scAccent : '#0f172a');
                            $metaColor = $isDarkTpl ? '#f8fafc' : '#475569';
                            $subMetaColor = $isDarkTpl ? '#e2e8f0' : '#64748b';
                        @endphp
                        <td style="width: {{ $subWidth }}%; vertical-align: top; background-color: {{ $cardBg }}; border: 1px solid {{ $cardBorder }}; border-left: 3px solid {{ $isDarkTpl ? '#ffffff' : $scAccent }}; border-radius: 6px; padding: 6px 7px; page-break-inside: avoid;">
                            <table style="width: 100%; border-collapse: collapse;">
                                <tr>
                                    @if($chartConfig['show_photo'])
                                        <td style="width: 34px; vertical-align: middle; padding-right: 6px;">
                                            @if(!empty($subChild['photo_data_uri']))
                                                <img src="{{ $subChild['photo_data_uri'] }}" style="width: 28px; height: 28px; border-radius: 14px; border: 1px solid {{ $isDarkTpl ? '#ffffff' : $scAccent }}; display: block;" alt="">
                                            @else
                                                <table style="border-collapse: collapse;">
                                                    <tr>
                                                        <td style="width: 28px; height: 28px; border-radius: 14px; background-color: {{ $isDarkTpl ? $deepTone : $scAccent }}; color: #ffffff; text-align: center; vertical-align: middle; font-weight: bold; font-size: 8.5px; border: 1px solid {{ $isDarkTpl ? '#ffffff' : $scAccent }};">
                                                            {{ $subChild['initials'] }}
                                                        </td>
                                                    </tr>
                                                </table>
                                            @endif
                                        </td>
                                    @endif
                                    <td style="vertical-align: middle; line-height: 1.28;">
                                        <div style="font-weight: bold; font-size: 8px; color: {{ $nameColor }};">
                                            {{ $subChild['full_name'] }}
                                            @if($chartConfig['show_emp_id'])
                                                <span style="font-size: 6.5px; font-weight: normal; color: {{ $subMetaColor }};">#{{ $subChild['employee_number'] }}</span>
                                            @endif
                                        </div>
                                        @if($chartConfig['show_title'])
                                            <div style="font-size: 7px; color: {{ $metaColor }}; margin-top: 1px;">{{ $subChild['job_title'] }}</div>
                                        @endif
                                        @if($chartConfig['show_department'])
                                            <div style="font-size: 6.6px; color: {{ $subMetaColor }}; margin-top: 1px;">{{ $subChild['department_name'] }}</div>
                                        @endif
                                        @if($chartConfig['show_report_count'] && count($scSubKids) > 0)
                                            <div style="font-size: 6.4px; font-weight: bold; color: {{ $isDarkTpl ? '#ffffff' : $deepTone }}; margin-top: 2px;">+{{ count($scSubKids) }} Team</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    @endforeach
                    @for($pad = count($subChunk); $pad < $subCols; $pad++)
                        <td style="width: {{ $subWidth }}%; border: none; background: transparent;"></td>
                    @endfor
                </tr>

                @foreach($subChunk as $scIdx => $subChild)
                    @php
                        $nextVisited = array_merge($visited, [(int) $subChild['id']]);
                        $scHasMore = count(array_filter(
                            $childrenByManager[$subChild['id']] ?? [],
                            static fn (array $gc): bool => ! in_array((int) $gc['id'], $nextVisited, true)
                        )) > 0;
                        $scAccent = $tpl === 'horizontal_pill'
                            ? $branchColors[($safeDepth + $scIdx) % count($branchColors)]
                            : $accentColor;
                    @endphp
                    @if($scHasMore)
                        <tr>
                            <td colspan="{{ $subCols }}" style="padding: 0; border: none; background: transparent;">
                                @include('exports.partials.org-chart-pdf-subtree', [
                                    'parent' => $subChild,
                                    'childrenByManager' => $childrenByManager,
                                    'chartConfig' => $chartConfig,
                                    'tpl' => $tpl,
                                    'depth' => $safeDepth + 1,
                                    'visited' => $nextVisited,
                                    'branchColors' => $branchColors,
                                    'accentColor' => $accentColor,
                                    'deepTone' => $deepTone,
                                    'softCanvas' => $softCanvas,
                                    'parentBranchColor' => $scAccent,
                                ])
                            </td>
                        </tr>
                    @endif
                @endforeach
            @endforeach
        </table>
    </div>
@endif
