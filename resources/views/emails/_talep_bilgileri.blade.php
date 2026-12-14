{{-- 14 Aralık 2026 (kullanıcı kararı): kuruma giden her talep bildiriminde talebin TÜM bilgileri - kurum aileyi hemen arayıp
     gerçek talep olduğunu görebilsin. Değişken: $lead (FacilityInterestLead). --}}
@php $__not = $lead->tamNot(); @endphp
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;border:1px solid #e5e7eb;border-radius:10px;border-collapse:separate;margin:12px 0;">
  <tr><td style="padding:10px 14px;font-size:13px;color:#6b7280;width:110px;">Ad Soyad</td><td style="padding:10px 14px;font-size:15px;font-weight:bold;color:#111827;">{{ $lead->full_name ?: '-' }}</td></tr>
  <tr><td style="padding:10px 14px;font-size:13px;color:#6b7280;border-top:1px solid #f3f4f6;">Telefon</td><td style="padding:10px 14px;font-size:15px;font-weight:bold;border-top:1px solid #f3f4f6;">@if($lead->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $lead->phone) }}" style="color:#1d4ed8;">{{ $lead->phone }}</a>@else - @endif</td></tr>
  @if($lead->email)<tr><td style="padding:10px 14px;font-size:13px;color:#6b7280;border-top:1px solid #f3f4f6;">E-posta</td><td style="padding:10px 14px;font-size:14px;border-top:1px solid #f3f4f6;">{{ $lead->email }}</td></tr>@endif
  <tr><td style="padding:10px 14px;font-size:13px;color:#6b7280;border-top:1px solid #f3f4f6;">Talep tarihi</td><td style="padding:10px 14px;font-size:14px;border-top:1px solid #f3f4f6;">{{ $lead->created_at?->locale('tr')->translatedFormat('j F Y H:i') }}</td></tr>
  @if(filled($__not))<tr><td style="padding:10px 14px;font-size:13px;color:#6b7280;border-top:1px solid #f3f4f6;vertical-align:top;">Notu</td><td style="padding:10px 14px;font-size:14px;border-top:1px solid #f3f4f6;white-space:pre-line;">{{ $__not }}</td></tr>@endif
</table>
