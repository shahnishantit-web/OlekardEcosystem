import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:uuid/uuid.dart';
import '../../../../core/di/providers.dart';
import '../../../../core/api/feature_read_cache.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../core/theme/ok_theme_extension.dart';
import '../../../../shared/widgets/consumer_loading_view.dart';
import '../../../../shared/widgets/consumer_back_button.dart';
import '../widgets/funeral_locality_prompt.dart';
import '../../../wallet/presentation/wallet_providers.dart';

String _funeralCaseStatusLine(Map<String, dynamic> row) {
  final status = (row['status'] ?? 'unknown').toString().replaceAll('_', ' ');
  final payout = row['payout_status'];
  final payoutLabel = payout == 'settlement_pending'
      ? ' · Settlement pending'
      : payout == 'settlement_follow_up'
          ? ' · Settlement needs follow-up'
          : payout == 'settled'
              ? ' · Settlement completed'
              : '';
  final reason = row['decision_reason'];
  return '$status$payoutLabel${reason == null ? '' : ' · $reason'}';
}

class FuneralObligationItem {
  final String id;
  final String collectionId;
  final String organisationId;
  final String organisationName;
  final String communityName;
  final String collectionPurpose;
  final int amountMinor;
  final String currencyCode;
  final String status;
  final String fulfilmentStatus;
  final String collectionStatus;

  const FuneralObligationItem({
    required this.id,
    required this.collectionId,
    required this.organisationId,
    required this.organisationName,
    required this.communityName,
    required this.collectionPurpose,
    required this.amountMinor,
    required this.currencyCode,
    required this.status,
    required this.fulfilmentStatus,
    required this.collectionStatus,
  });

  factory FuneralObligationItem.fromJson(Map<String, dynamic> json) =>
      FuneralObligationItem(
        id: json['id'] as String? ?? '',
        collectionId: json['collection_id'] as String? ?? '',
        organisationId: json['organisation_id'] as String? ?? '',
        organisationName:
            json['organisation_name'] as String? ?? 'Organisation',
        communityName: json['community_name'] as String? ?? 'Community',
        collectionPurpose: json['collection_purpose'] as String? ??
            'Community funeral assistance contribution',
        amountMinor: (json['amount_minor'] as num?)?.toInt() ?? 2000,
        currencyCode: json['currency_code'] as String? ?? 'BWP',
        status: json['status'] as String? ?? 'unpaid',
        fulfilmentStatus: json['fulfilment_status'] as String? ?? 'pending',
        collectionStatus: json['collection_status'] as String? ?? 'active',
      );

  bool get isPayable =>
      collectionStatus == 'active' &&
      status == 'unpaid' &&
      fulfilmentStatus == 'pending';
  bool get isFulfilled =>
      fulfilmentStatus == 'fulfilled' || status == 'confirmed';
  bool get isCaseCompleted => collectionStatus == 'closed';
  bool get isInReview =>
      status == 'late_review' || fulfilmentStatus == 'held_for_review';
  bool get isProcessing => status == 'pending' || status == 'processing';
}

final funeralObligationsProvider =
    FutureProvider.autoDispose<List<FuneralObligationItem>>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'funeral') ref.invalidateSelf();
  });
  final dio = ref.watch(apiClientProvider).dio;
  final address = await ref.watch(funeralAddressProvider.future);
  if (address == null || address['city_id'] == null) return const [];
  final response = await dio.get('/api/v1/community/funeral/my/obligations');
  final data = response.data['data'] as List<dynamic>? ?? [];
  return data
      .map((item) =>
          FuneralObligationItem.fromJson(item as Map<String, dynamic>))
      .toList();
}, retry: (retryCount, error) => null);

final funeralAddressProvider =
    FutureProvider.autoDispose<Map<String, dynamic>?>(
  (ref) async {
    ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
      if (update.asData?.value == 'profile') ref.invalidateSelf();
    });
    final dio = ref.watch(apiClientProvider).dio;
    final response = await dio.get<Object?>('/v1/identity/profile/address');
    final body = response.data;
    final data = body is Map ? body['data'] : null;
    return data is Map ? Map<String, dynamic>.from(data) : null;
  },
  retry: (retryCount, error) => null,
);

class FuneralPublicCase {
  const FuneralPublicCase(
      {required this.id,
      required this.organisationId,
      required this.communityName,
      required this.summary,
      required this.description,
      required this.currency,
      required this.confirmedMinor,
      required this.targetMinor,
      required this.deadline,
      required this.isDemo});
  final String id,
      organisationId,
      communityName,
      summary,
      description,
      currency;
  final int confirmedMinor;
  final int? targetMinor;
  final DateTime? deadline;
  final bool isDemo;
  factory FuneralPublicCase.fromJson(Map<String, dynamic> r) =>
      FuneralPublicCase(
          id: r['id']?.toString() ?? '',
          organisationId: r['organisation_id']?.toString() ?? '',
          communityName: r['community_name']?.toString() ?? 'Community',
          summary: r['summary']?.toString() ?? 'Funeral Assistance',
          description: r['public_description']?.toString() ?? '',
          currency: r['currency_code']?.toString() ?? 'BWP',
          confirmedMinor: (r['confirmed_amount_minor'] as num?)?.toInt() ?? 0,
          targetMinor: (r['target_amount_minor'] as num?)?.toInt(),
          isDemo: r['is_demo'] == true,
          deadline:
              DateTime.tryParse(r['contribution_deadline']?.toString() ?? ''));
}

final funeralPublicCasesProvider =
    FutureProvider.autoDispose<List<FuneralPublicCase>>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, u) {
    if (u.asData?.value == 'funeral' || u.asData?.value == 'profile')
      ref.invalidateSelf();
  });
  final r = await ref
      .watch(apiClientProvider)
      .dio
      .get<Object?>('/api/v1/community/funeral/cases');
  final b = r.data;
  final d = b is Map ? b['data'] : null;
  return d is List
      ? d
          .whereType<Map>()
          .map((x) => FuneralPublicCase.fromJson(Map<String, dynamic>.from(x)))
          .toList(growable: false)
      : const [];
}, retry: (n, e) => null);
final funeralLocationEligibilityProvider =
    FutureProvider.autoDispose<Map<String, dynamic>>((ref) async {
  final r = await ref
      .watch(apiClientProvider)
      .dio
      .get<Object?>('/api/v1/community/funeral/my/location-eligibility');
  final b = r.data;
  final d = b is Map ? b['data'] : null;
  return d is Map ? Map<String, dynamic>.from(d) : const {};
}, retry: (n, e) => null);
final funeralEligibleCommunitiesProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
  final r = await ref
      .watch(apiClientProvider)
      .dio
      .get<Object?>('/api/v1/community/funeral/my/eligible-communities');
  final b = r.data;
  final d = b is Map ? b['data'] : null;
  return d is List
      ? d
          .whereType<Map>()
          .map((x) => Map<String, dynamic>.from(x))
          .toList(growable: false)
      : const [];
}, retry: (n, e) => null);
final funeralMyCasesProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, u) {
    if (u.asData?.value == 'funeral') ref.invalidateSelf();
  });
  final r = await ref
      .watch(apiClientProvider)
      .dio
      .get<Object?>('/api/v1/community/funeral/my/cases');
  final b = r.data;
  final d = b is Map ? b['data'] : null;
  return d is List
      ? d
          .whereType<Map>()
          .map((x) => Map<String, dynamic>.from(x))
          .toList(growable: false)
      : const [];
}, retry: (n, e) => null);
final funeralCaseContributionsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
  final r = await ref
      .watch(apiClientProvider)
      .dio
      .get<Object?>('/api/v1/community/funeral/my/case-contributions');
  final b = r.data;
  final d = b is Map ? b['data'] : null;
  return d is List
      ? d
          .whereType<Map>()
          .map((x) => Map<String, dynamic>.from(x))
          .toList(growable: false)
      : const [];
}, retry: (n, e) => null);

class FuneralPublicCaseCatalogue extends ConsumerWidget {
  const FuneralPublicCaseCatalogue({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cases = ref.watch(funeralPublicCasesProvider);
    final eligibility = ref.watch(funeralLocationEligibilityProvider);
    final mine = ref.watch(funeralMyCasesProvider);
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text('Cases in your community',
          style: Theme.of(context).textTheme.titleMedium),
      eligibility.when(
          data: (s) => s['location_verified'] == true
              ? TextButton.icon(
                  onPressed: () => _request(context, ref),
                  icon: const Icon(Icons.add),
                  label: const Text('Request Funeral Assistance'))
              : Card(
                  child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Text(s['message']?.toString() ??
                          'Admin verification of your City/Town is required.'))),
          loading: () => const LinearProgressIndicator(),
          error: (_, __) => const SizedBox.shrink()),
      cases.when(
          data: (rows) => rows.isEmpty
              ? const Text(
                  'No open cases are available for your verified City/Town.')
              : Column(
                  children: rows
                      .map((item) => Card(
                          child: ListTile(
                              title: Text(item.summary),
                              subtitle: Text(
                                  '${item.communityName} · ${item.currency} ${(item.confirmedMinor / 100).toStringAsFixed(2)} raised${item.targetMinor == null ? '' : ' / ${(item.targetMinor! / 100).toStringAsFixed(2)}'}'),
                              onTap: () => _contribute(context, ref, item))))
                      .toList()),
          loading: () => const LinearProgressIndicator(),
          error: (e, _) => Text('Could not load cases: $e')),
      const SizedBox(height: 10),
      Text('My requests', style: Theme.of(context).textTheme.titleMedium),
      mine.when(
          data: (rows) => rows.isEmpty
              ? const Text('You have not submitted a request.')
              : Column(
                  children: rows
                      .map((r) => ListTile(
                          title: Text(
                              r['summary']?.toString() ?? 'Funeral Assistance'),
                          trailing: r['status'] == 'returned_for_changes'
                              ? IconButton(
                                  tooltip: 'Correct returned request',
                                  icon: const Icon(Icons.edit_outlined),
                                  onPressed: () =>
                                      _correctReturnedCase(context, ref, r),
                                )
                              : null,
                          subtitle: Text(_funeralCaseStatusLine(r))))
                      .toList()),
          loading: () => const LinearProgressIndicator(),
          error: (_, __) => const Text('Could not load your requests.'))
    ]);
  }

  Future<void> _request(BuildContext context, WidgetRef ref) async {
    final communities =
        await ref.read(funeralEligibleCommunitiesProvider.future);
    if (communities.isEmpty) {
      if (context.mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text(
                'No active community is configured for your verified City/Town.')));
      return;
    }
    final s = TextEditingController(),
        d = TextEditingController(),
        c = TextEditingController(),
        e = TextEditingController();
    String? id = communities.first['id']?.toString();
    bool consent = false;
    final data = await showDialog<Map<String, dynamic>>(
        context: context,
        builder: (context) => StatefulBuilder(
            builder: (context, set) => AlertDialog(
                    title: const Text('Request Funeral Assistance'),
                    content: SingleChildScrollView(
                        child:
                            Column(mainAxisSize: MainAxisSize.min, children: [
                      DropdownButtonFormField<String>(
                          initialValue: id,
                          items: communities
                              .map((x) => DropdownMenuItem(
                                  value: x['id'].toString(),
                                  child: Text(x['display_name'].toString())))
                              .toList(),
                          onChanged: (v) => set(() => id = v)),
                      TextField(
                          controller: s,
                          decoration:
                              const InputDecoration(labelText: 'Case summary')),
                      TextField(
                          controller: d,
                          maxLines: 3,
                          decoration: const InputDecoration(
                              labelText: 'Public details')),
                      TextField(
                          controller: c,
                          decoration: const InputDecoration(
                              labelText: 'Family contact')),
                      TextField(
                          controller: e,
                          decoration: const InputDecoration(
                              labelText: 'Evidence reference')),
                      CheckboxListTile(
                          value: consent,
                          onChanged: (v) => set(() => consent = v ?? false),
                          title:
                              const Text('I consent to share the case summary'))
                    ])),
                    actions: [
                      TextButton(
                          onPressed: () => Navigator.pop(context),
                          child: const Text('Cancel')),
                      FilledButton(
                          onPressed: consent &&
                                  s.text.isNotEmpty &&
                                  d.text.isNotEmpty &&
                                  c.text.isNotEmpty &&
                                  e.text.isNotEmpty
                              ? () => Navigator.pop(context, {
                                    'community_id': id,
                                    'summary': s.text.trim(),
                                    'public_description': d.text.trim(),
                                    'family_contact': c.text.trim(),
                                    'evidence_reference': e.text.trim(),
                                    'consent': true,
                                    'currency_code': 'BWP'
                                  })
                              : null,
                          child: const Text('Submit'))
                    ])));
    s.dispose();
    d.dispose();
    c.dispose();
    e.dispose();
    if (data == null) return;
    try {
      await ref.read(apiClientProvider).dio.post(
          '/api/v1/community/funeral/cases/customer',
          data: data,
          options: Options(headers: {'Idempotency-Key': const Uuid().v4()}));
      ref.invalidate(funeralMyCasesProvider);
      FeatureReadCache.instance.invalidateTag('funeral');
    } catch (_) {
      if (context.mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text(
                'Could not submit your request. Verify your City/Town and required evidence.')));
    }
  }

  Future<void> _correctReturnedCase(
      BuildContext context, WidgetRef ref, Map<String, dynamic> row) async {
    final summary =
        TextEditingController(text: row['summary']?.toString() ?? '');
    final description = TextEditingController(
        text: row['public_description']?.toString() ?? '');
    final evidence = TextEditingController(
        text: row['evidence_reference']?.toString() ?? '');
    final contact = TextEditingController();
    bool consent = false;
    final values = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (context) => StatefulBuilder(
          builder: (context, setDialog) => AlertDialog(
                title: const Text('Correct returned request'),
                content: SingleChildScrollView(
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                  TextField(
                      controller: summary,
                      decoration:
                          const InputDecoration(labelText: 'Case summary')),
                  TextField(
                      controller: description,
                      maxLines: 3,
                      decoration:
                          const InputDecoration(labelText: 'Public details')),
                  TextField(
                      controller: contact,
                      decoration:
                          const InputDecoration(labelText: 'Family contact')),
                  TextField(
                      controller: evidence,
                      decoration: const InputDecoration(
                          labelText: 'Evidence reference')),
                  CheckboxListTile(
                      value: consent,
                      onChanged: (value) =>
                          setDialog(() => consent = value ?? false),
                      title: const Text('I consent to share the case summary')),
                ])),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(context),
                      child: const Text('Cancel')),
                  FilledButton(
                      onPressed: consent &&
                              summary.text.trim().isNotEmpty &&
                              description.text.trim().isNotEmpty &&
                              contact.text.trim().isNotEmpty &&
                              evidence.text.trim().isNotEmpty
                          ? () => Navigator.pop(context, {
                                'summary': summary.text.trim(),
                                'public_description': description.text.trim(),
                                'family_contact': contact.text.trim(),
                                'evidence_reference': evidence.text.trim(),
                                'consent': true
                              })
                          : null,
                      child: const Text('Resubmit')),
                ],
              )),
    );
    summary.dispose();
    description.dispose();
    evidence.dispose();
    contact.dispose();
    if (values == null || !context.mounted) {
      return;
    }
    try {
      await ref.read(apiClientProvider).dio.patch<Object?>(
            '/api/v1/community/funeral/cases/${row['id']}/resubmit',
            data: values,
            options: Options(headers: {'Idempotency-Key': const Uuid().v4()}),
          );
      ref.invalidate(funeralMyCasesProvider);
      FeatureReadCache.instance.invalidateTag('funeral');
    } catch (_) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Could not resubmit the corrected request.')));
      }
    }
  }

  Future<void> _contribute(
      BuildContext context, WidgetRef ref, FuneralPublicCase item) async {
    if (item.isDemo) {
      await showDialog<void>(context: context, builder: (context) => AlertDialog(
        title: Text(item.summary),
        content: Text('${item.description}\n\nDEMO CASE · This case is shown for demonstration only. Contributions and payouts are disabled.'),
        actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Close'))],
      ));
      return;
    }
    final amount = TextEditingController();
    final minor = await showDialog<int>(
        context: context,
        builder: (context) => AlertDialog(
                title: Text(item.summary),
                content: TextField(
                    controller: amount,
                    keyboardType:
                        const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(
                        labelText: 'Contribution amount (${item.currency})')),
                actions: [
                  TextButton(
                      onPressed: () => Navigator.pop(context),
                      child: const Text('Cancel')),
                  FilledButton(
                      onPressed: () => Navigator.pop(context,
                          ((double.tryParse(amount.text) ?? 0) * 100).round()),
                      child: const Text('Continue'))
                ]));
    amount.dispose();
    if (minor == null || minor < 1 || !context.mounted) return;
    try {
      final dio = ref.read(apiClientProvider).dio;
      final r = await dio.post<Object?>(
          '/api/v1/community/funeral/cases/${item.id}/contributions',
          data: {'amount_minor': minor},
          options: Options(headers: {'Idempotency-Key': const Uuid().v4()}));
      final row = (r.data as Map)['data'] as Map;
      final payment = FuneralObligationItem(
          id: row['id'].toString(),
          collectionId: item.id,
          organisationId: item.organisationId,
          organisationName: 'OleKard Community',
          communityName: item.communityName,
          collectionPurpose: item.summary,
          amountMinor: minor,
          currencyCode: item.currency,
          status: 'unpaid',
          fulfilmentStatus: 'pending',
          collectionStatus: 'active');
      final paid = await showModalBottomSheet<bool>(
          context: context,
          isScrollControlled: true,
          useSafeArea: true,
          builder: (_) => FractionallySizedBox(
              heightFactor: .94,
              child: FuneralContributionPaymentSheet(
                  item: payment,
                  dio: dio,
                  purposeType: 'funeral_case_contribution')));
      if (paid == true) {
        ref.invalidate(funeralPublicCasesProvider);
        ref.invalidate(funeralCaseContributionsProvider);
        FeatureReadCache.instance.invalidateTag('funeral');
      }
    } catch (_) {
      if (context.mounted)
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
            content: Text('Could not start this contribution.')));
    }
  }
}

/* Legacy duplicate case widget removed from the active Consumer entry point.
class FuneralPublicCase {
  const FuneralPublicCase({required this.id,required this.organisationId,required this.communityId,required this.communityName,required this.summary,required this.description,required this.currency,required this.confirmedMinor,required this.targetMinor,required this.deadline});
  final String id,organisationId,communityId,communityName,summary,description,currency;
  final int confirmedMinor; final int? targetMinor; final DateTime? deadline;
  factory FuneralPublicCase.fromJson(Map<String,dynamic> row)=>FuneralPublicCase(id:row['id']?.toString()??'',organisationId:row['organisation_id']?.toString()??'',communityId:row['community_id']?.toString()??'',communityName:row['community_name']?.toString()??'Community',summary:row['summary']?.toString()??'Funeral Assistance',description:row['public_description']?.toString()??'',currency:row['currency_code']?.toString()??'BWP',confirmedMinor:(row['confirmed_amount_minor'] as num?)?.toInt()??0,targetMinor:(row['target_amount_minor'] as num?)?.toInt(),deadline:DateTime.tryParse(row['contribution_deadline']?.toString()??''));
}
final funeralPublicCasesProvider=FutureProvider.autoDispose<List<FuneralPublicCase>>((ref)async{ref.listen(featureReadCacheRevalidatedProvider,(_,update){if(update.asData?.value=='funeral'||update.asData?.value=='profile')ref.invalidateSelf();});final response=await ref.watch(apiClientProvider).dio.get<Object?>('/api/v1/community/funeral/cases');final body=response.data;final data=body is Map?body['data']:null;return data is List?data.whereType<Map>().map((row)=>FuneralPublicCase.fromJson(Map<String,dynamic>.from(row))).toList(growable:false):const [];},retry:(retryCount,error)=>null);
final funeralLocationEligibilityProvider=FutureProvider.autoDispose<Map<String,dynamic>>((ref)async{final response=await ref.watch(apiClientProvider).dio.get<Object?>('/api/v1/community/funeral/my/location-eligibility');final body=response.data;final data=body is Map?body['data']:null;return data is Map?Map<String,dynamic>.from(data):const {};},retry:(retryCount,error)=>null);
final funeralCaseContributionsProvider=FutureProvider.autoDispose<List<Map<String,dynamic>>>((ref)async{final response=await ref.watch(apiClientProvider).dio.get<Object?>('/api/v1/community/funeral/my/case-contributions');final body=response.data;final data=body is Map?body['data']:null;return data is List?data.whereType<Map>().map((row)=>Map<String,dynamic>.from(row)).toList(growable:false):const [];},retry:(retryCount,error)=>null);

class FuneralPublicCaseCatalogue extends ConsumerWidget {
  const FuneralPublicCaseCatalogue({super.key});
  @override Widget build(BuildContext context,WidgetRef ref){final cases=ref.watch(funeralPublicCasesProvider);final eligibility=ref.watch(funeralLocationEligibilityProvider);return Column(crossAxisAlignment:CrossAxisAlignment.start,children:[Text('Cases in your community',style:Theme.of(context).textTheme.titleMedium),const SizedBox(height:8),eligibility.when(data:(state)=>state['location_verified']==true?const SizedBox.shrink():Card(child:Padding(padding:const EdgeInsets.all(12),child:Text((state['message'] as String?)??'Your City/Town must be verified by Admin before cases can be shown.'))),loading:()=>const LinearProgressIndicator(),error:(_,__)=>const SizedBox.shrink()),cases.when(data:(rows)=>rows.isEmpty?const Padding(padding:EdgeInsets.symmetric(vertical:12),child:Text('There are no open Funeral Assistance cases for your verified City/Town.')):Column(children:rows.map((item)=>Card(child:ListTile(title:Text(item.summary),subtitle:Text('${item.communityName} · ${item.currency} ${(item.confirmedMinor/100).toStringAsFixed(2)} raised${item.targetMinor==null?'':' of ${(item.targetMinor!/100).toStringAsFixed(2)}'}${item.deadline==null?'':' · deadline ${DateFormat.yMMMd().format(item.deadline!.toLocal())}'}'),isThreeLine:true,onTap:()=>_showCase(context,ref,item))).toList()),loading:()=>const LinearProgressIndicator(),error:(e,__)=>Text('Could not load cases: $e'))]);}
  Future<void> _showCase(BuildContext context,WidgetRef ref,FuneralPublicCase item)async{final amount=TextEditingController();final minor=await showDialog<int>(context:context,builder:(context)=>AlertDialog(title:Text(item.summary),content:Column(mainAxisSize:MainAxisSize.min,children:[Text(item.description),TextField(controller:amount,keyboardType:const TextInputType.numberWithOptions(decimal:true),decoration:InputDecoration(labelText:'Contribution amount (${item.currency})'))]),actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Cancel')),FilledButton(onPressed:()=>Navigator.pop(context,((double.tryParse(amount.text)??0)*100).round()),child:const Text('Continue'))]));amount.dispose();if(minor==null||minor<1||!context.mounted)return;try{final dio=ref.read(apiClientProvider).dio;final response=await dio.post<Object?>('/api/v1/community/funeral/cases/${item.id}/contributions',data:{'amount_minor':minor},options:Options(headers:{'Idempotency-Key':const Uuid().v4()}));final raw=(response.data as Map)['data'] as Map;final payItem=FuneralObligationItem(id:raw['id'].toString(),collectionId:item.id,organisationId:item.organisationId,organisationName:'OleKard Community',communityName:item.communityName,collectionPurpose:item.summary,amountMinor:minor,currencyCode:item.currency,status:'unpaid',fulfilmentStatus:'pending',collectionStatus:'active');final paid=await showModalBottomSheet<bool>(context:context,isScrollControlled:true,useSafeArea:true,builder:(_)=>FractionallySizedBox(heightFactor:.94,child:FuneralContributionPaymentSheet(item:payItem,dio:dio,purposeType:'funeral_case_contribution')));if(paid==true){ref.invalidate(funeralPublicCasesProvider);ref.invalidate(funeralCaseContributionsProvider);FeatureReadCache.instance.invalidateTag('funeral');}}catch(error){if(context.mounted)ScaffoldMessenger.of(context).showSnackBar(SnackBar(content:Text(error is DioException?'Could not start contribution.':error.toString())));}}
}

*/
class FuneralContributionItem {
  const FuneralContributionItem({
    required this.paymentIntentId,
    required this.obligationId,
    required this.collectionId,
    required this.title,
    required this.communityName,
    required this.amountMinor,
    required this.currencyCode,
    required this.status,
    required this.paymentDate,
    required this.receiptAvailable,
  });

  final String paymentIntentId;
  final String obligationId;
  final String collectionId;
  final String title;
  final String communityName;
  final int amountMinor;
  final String currencyCode;
  final String status;
  final DateTime paymentDate;
  final bool receiptAvailable;

  String get shortReference => paymentIntentId.length <= 10
      ? paymentIntentId
      : paymentIntentId.substring(paymentIntentId.length - 10).toUpperCase();
}

final funeralContributionsProvider =
    FutureProvider.autoDispose<List<FuneralContributionItem>>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'funeral') ref.invalidateSelf();
  });
  final dio = ref.watch(apiClientProvider).dio;
  List<FuneralObligationItem> obligations;
  try {
    obligations = await ref.watch(funeralObligationsProvider.future);
  } catch (_) {
    obligations = const [];
  }
  final byId = {for (final item in obligations) item.id: item};
  final rows = <Map<String, dynamic>>[];
  var page = 1;
  var lastPage = 1;
  do {
    final response = await dio.get<Object?>(
      '/api/v1/payment/history',
      queryParameters: {
        'purpose_type': 'funeral_contribution',
        'page': page,
        'per_page': 100,
      },
    );
    final body = response.data;
    if (body is! Map) break;
    final data = body['data'];
    if (data is List) {
      rows.addAll(data.whereType<Map>().map(
          (row) => Map<String, dynamic>.from(row.cast<dynamic, dynamic>())));
    }
    final meta = body['meta'];
    final nextLastPage = meta is Map
        ? int.tryParse(
            (meta['last_page'] ?? meta['lastPage'] ?? '1').toString())
        : null;
    lastPage = nextLastPage ?? page;
    page++;
  } while (page <= lastPage);

  final legacyRows = rows.map((row) {
    final obligationId = (row['purposeReference'] ??
            row['purpose_reference'] ??
            row['purpose_ref'] ??
            '')
        .toString();
    final obligation = byId[obligationId];
    final paymentIntentId =
        (row['paymentReference'] ?? row['payment_reference'] ?? row['id'] ?? '')
            .toString();
    final paymentDate = DateTime.tryParse((row['paymentDate'] ??
                row['payment_date'] ??
                row['createdAt'] ??
                row['created_at'] ??
                '')
            .toString()) ??
        DateTime.fromMillisecondsSinceEpoch(0);
    final status = (row['paymentStatus'] ??
            row['payment_status'] ??
            row['status'] ??
            'processing')
        .toString()
        .toLowerCase();
    final rawAmount = row['originalAmountMinor'] ??
        row['original_amount_minor'] ??
        row['amount_minor'] ??
        row['amount'] ??
        0;
    final amountMinor = rawAmount is num
        ? rawAmount.toInt()
        : int.tryParse(rawAmount.toString()) ?? 0;
    return FuneralContributionItem(
      paymentIntentId: paymentIntentId,
      obligationId: obligationId,
      collectionId: obligation?.collectionId ?? '',
      title: obligation?.collectionPurpose ?? 'Community funeral contribution',
      communityName: obligation?.communityName ?? '',
      amountMinor: amountMinor,
      currencyCode:
          (row['currencyCode'] ?? row['currency_code'] ?? 'BWP').toString(),
      status: status,
      paymentDate: paymentDate,
      receiptAvailable: status == 'confirmed' &&
          obligation != null &&
          obligation.isFulfilled &&
          paymentIntentId.isNotEmpty,
    );
  }).toList(growable: false);
  try {
    final response = await dio
        .get<Object?>('/api/v1/community/funeral/my/case-contributions');
    final body = response.data;
    final data = body is Map ? body['data'] : null;
    if (data is List) {
      for (final raw in data.whereType<Map>()) {
        final row = Map<String, dynamic>.from(raw);
        final intent = (row['payment_intent_id'] ?? '').toString();
        final status = (row['status'] ?? 'pending').toString().toLowerCase();
        legacyRows.add(FuneralContributionItem(
            paymentIntentId:
                intent.isEmpty ? (row['id'] ?? '').toString() : intent,
            obligationId: (row['id'] ?? '').toString(),
            collectionId: (row['case_id'] ?? '').toString(),
            title: (row['summary'] ?? 'Funeral Assistance contribution')
                .toString(),
            communityName: (row['community_name'] ?? '').toString(),
            amountMinor: (row['amount_minor'] as num?)?.toInt() ?? 0,
            currencyCode: (row['currency_code'] ?? 'BWP').toString(),
            status: status,
            paymentDate:
                DateTime.tryParse((row['created_at'] ?? '').toString()) ??
                    DateTime.fromMillisecondsSinceEpoch(0),
            receiptAvailable: status == 'confirmed' && intent.isNotEmpty));
      }
    }
  } catch (_) {}
  return legacyRows;
});

enum _SupportFilter { all, due, paid, completed }

class FuneralAssistanceScreen extends ConsumerStatefulWidget {
  const FuneralAssistanceScreen({super.key, this.collectionId});

  final String? collectionId;

  @override
  ConsumerState<FuneralAssistanceScreen> createState() =>
      _FuneralAssistanceScreenState();
}

class _FuneralAssistanceScreenState
    extends ConsumerState<FuneralAssistanceScreen> with WidgetsBindingObserver {
  _SupportFilter _filter = _SupportFilter.all;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      ref.invalidate(funeralObligationsProvider);
      ref.invalidate(funeralContributionsProvider);
    }
  }

  final _casesSectionKey = GlobalKey();

  @override
  Widget build(BuildContext context) {
    final asyncObligations = ref.watch(funeralObligationsProvider);
    final addressAsync = ref.watch(funeralAddressProvider);
    final walletAsync = ref.watch(walletProvider);
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        leading: const ConsumerBackButton(fallbackLocation: '/services'),
        title: const Text('Funeral Assistance'),
        actions: [
          IconButton(
            tooltip: 'My Contributions',
            onPressed: () => context.push('/services/funeral/contributions'),
            icon: const Icon(Icons.receipt_long_outlined),
          ),
          const SizedBox(width: 8),
        ],
      ),
      body: addressAsync.when(
        loading: () => const _SupportLoadingView(),
        error: (error, _) => _SupportErrorView(
          onRetry: () {
            FeatureReadCache.instance.invalidateTag('profile');
            ref.invalidate(funeralAddressProvider);
          },
        ),
        data: (address) => address == null || address['city_id'] == null
            ? RefreshIndicator(
                onRefresh: () {
                  FeatureReadCache.instance.invalidateTag('profile');
                  return ref.refresh(funeralAddressProvider.future);
                },
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(12, 8, 12, 32),
                  children: [
                    FuneralLocalityPrompt(
                      dio: ref.read(apiClientProvider).dio,
                      onSaved: () {
                        ref.invalidate(funeralAddressProvider);
                        ref.invalidate(funeralObligationsProvider);
                      },
                    ),
                  ],
                ),
              )
            : RefreshIndicator(
                onRefresh: () {
                  FeatureReadCache.instance.invalidateTag('funeral');
                  return ref.refresh(funeralObligationsProvider.future);
                },
                child: asyncObligations.when(
                  loading: () => const _SupportLoadingView(),
                  error: (error, _) => _SupportErrorView(
                    onRetry: () {
                      FeatureReadCache.instance.invalidateTag('funeral');
                      ref.invalidate(funeralObligationsProvider);
                    },
                  ),
                  data: (obligations) {
                    final due =
                        obligations.where((item) => item.isPayable).toList();
                    final dueByCurrency = <String, int>{};
                    for (final item in due) {
                      dueByCurrency.update(
                        item.currencyCode,
                        (amount) => amount + item.amountMinor,
                        ifAbsent: () => item.amountMinor,
                      );
                    }
                    final ordered = [...obligations];
                    if (widget.collectionId != null) {
                      ordered.sort((a, b) => a.collectionId ==
                              widget.collectionId
                          ? -1
                          : (b.collectionId == widget.collectionId ? 1 : 0));
                    }
                    final filtered = ordered.where(_matchesFilter).toList();
                    return ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.fromLTRB(18, 8, 18, 28),
                      children: [
                        Text('Community support during a time of loss',
                            style: theme.textTheme.bodyMedium?.copyWith(
                                color: theme.colorScheme.onSurfaceVariant)),
                        const SizedBox(height: 12),
                        _FuneralOverviewCard(
                          onOpenCases: () {
                            final target = _casesSectionKey.currentContext;
                            if (target != null) {
                              Scrollable.ensureVisible(
                                target,
                                duration: const Duration(milliseconds: 280),
                                curve: Curves.easeOut,
                              );
                            }
                          },
                          onContributions: () =>
                              context.push('/services/funeral/contributions'),
                        ),
                        const SizedBox(height: 14),
                        FuneralPublicCaseCatalogue(key: _casesSectionKey),
                        const SizedBox(height: 14),
                        _SupportSummaryBanner(
                          dueCount: due.length,
                          dueByCurrency: dueByCurrency,
                          walletBalance:
                              walletAsync.asData?.value.balanceMinorUnits,
                          walletCurrency:
                              walletAsync.asData?.value.currencyCode,
                        ),
                        const SizedBox(height: 20),
                        SingleChildScrollView(
                          scrollDirection: Axis.horizontal,
                          child: Row(children: [
                            for (final option in _SupportFilter.values)
                              Padding(
                                padding: const EdgeInsets.only(right: 8),
                                child: _SupportFilterChip(
                                  label: switch (option) {
                                    _SupportFilter.all => 'All',
                                    _SupportFilter.due => 'Due',
                                    _SupportFilter.paid => 'Paid',
                                    _SupportFilter.completed => 'Completed',
                                  },
                                  selected: _filter == option,
                                  onTap: () => setState(() => _filter = option),
                                ),
                              ),
                          ]),
                        ),
                        const SizedBox(height: 14),
                        if (filtered.isEmpty)
                          _SupportEmptyView(
                            filtered: obligations.isNotEmpty,
                          )
                        else ...[
                          Text('Existing household contributions',
                              style: theme.textTheme.titleMedium),
                          const SizedBox(height: 10),
                          for (final item in filtered)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: _ContributionCaseCard(
                                item: item,
                                onOpen: () => _openCase(item),
                              ),
                            ),
                        ],
                      ],
                    );
                  },
                ),
              ),
      ),
    );
  }

  bool _matchesFilter(FuneralObligationItem item) => switch (_filter) {
        _SupportFilter.all => true,
        _SupportFilter.due => item.isPayable,
        _SupportFilter.paid => item.isFulfilled,
        _SupportFilter.completed => item.isCaseCompleted,
      };

  void _openCase(FuneralObligationItem item) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => FuneralCaseDetailScreen(item: item),
    ));
  }
}

class FuneralCaseDetailScreen extends ConsumerWidget {
  const FuneralCaseDetailScreen({super.key, required this.item});

  final FuneralObligationItem item;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final history = ref.watch(funeralContributionsProvider).asData?.value ??
        const <FuneralContributionItem>[];
    final ownContribution =
        history.where((entry) => entry.obligationId == item.id).firstOrNull;
    return Scaffold(
      appBar: AppBar(
        leading:
            const ConsumerBackButton(fallbackLocation: '/services/funeral'),
        title: const Text('Funeral Case'),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(18, 8, 18, 24),
        children: [
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                color: AppColors.funeralAccent.withValues(alpha: .12),
                borderRadius: BorderRadius.circular(14),
              ),
              child: const Icon(Icons.volunteer_activism_outlined,
                  color: AppColors.funeralAccent),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(item.collectionPurpose,
                      style: theme.textTheme.titleLarge),
                  const SizedBox(height: 4),
                  Text(item.communityName,
                      style: theme.textTheme.bodyMedium?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant)),
                ],
              ),
            ),
          ]),
          const SizedBox(height: 18),
          Card(
            elevation: 0,
            shape:
                RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
            child: Padding(
              padding: const EdgeInsets.all(18),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Case details', style: theme.textTheme.titleMedium),
                    const SizedBox(height: 16),
                    _CaseDetailRow(
                        label: 'Organisation', value: item.organisationName),
                    const SizedBox(height: 12),
                    _CaseDetailRow(
                        label: 'Community', value: item.communityName),
                    const SizedBox(height: 12),
                    _CaseDetailRow(
                        label: 'Purpose', value: item.collectionPurpose),
                    const SizedBox(height: 12),
                    _CaseDetailRow(
                        label: 'Case reference',
                        value: _shortId(item.collectionId)),
                    const SizedBox(height: 12),
                    _CaseDetailRow(
                      label: 'Your household contribution',
                      value: _formatAmount(item.amountMinor, item.currencyCode),
                    ),
                    const SizedBox(height: 16),
                    _SupportStatusBadge(item: item),
                  ]),
            ),
          ),
          const SizedBox(height: 12),
          Card(
            color: theme.colorScheme.surfaceContainerHighest,
            child: const Padding(
              padding: EdgeInsets.all(14),
              child: Text(
                'Some case details aren’t available. The current case record does not include beneficiary household or community-wide contribution progress.',
              ),
            ),
          ),
          const SizedBox(height: 16),
          if (item.isFulfilled)
            Card(
              color: theme.colorScheme.primaryContainer,
              child: const Padding(
                padding: EdgeInsets.all(16),
                child: Text(
                    'Thank you. Your household contribution is recorded for this community case.'),
              ),
            )
          else if (item.isCaseCompleted)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text(
                    'This support case is complete and no longer accepts contributions.'),
              ),
            )
          else if (item.isInReview)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text(
                    'Your contribution is being reviewed by the community.'),
              ),
            )
          else if (item.isProcessing)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text(
                    'Your payment is processing. Refresh this screen to check for an update.'),
              ),
            )
          else if (!item.isPayable)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('This contribution is not currently available.'),
              ),
            ),
          if (item.isFulfilled &&
              ownContribution?.receiptAvailable == true) ...[
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: () => context.push(
                  '/activity/${ownContribution!.paymentIntentId}/receipt'),
              icon: const Icon(Icons.receipt_long_outlined),
              label: const Text('View receipt'),
            ),
          ],
        ],
      ),
      bottomNavigationBar: item.isPayable
          ? SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(18, 10, 18, 14),
                child: FilledButton(
                  onPressed: () => _openPaymentSheet(context, ref),
                  child: Text(
                      'Contribute ${_formatAmount(item.amountMinor, item.currencyCode)}'),
                ),
              ),
            )
          : null,
    );
  }

  Future<void> _openPaymentSheet(BuildContext context, WidgetRef ref) async {
    final result = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.transparent,
      builder: (_) => FuneralContributionPaymentSheet(
        item: item,
        dio: ref.read(apiClientProvider).dio,
      ),
    );
    if (result == true) {
      ref.invalidate(funeralObligationsProvider);
      ref.invalidate(funeralContributionsProvider);
      ref.invalidate(walletProvider);
    }
  }
}

class FuneralContributionsScreen extends ConsumerStatefulWidget {
  const FuneralContributionsScreen({super.key});

  @override
  ConsumerState<FuneralContributionsScreen> createState() =>
      _FuneralContributionsScreenState();
}

class _FuneralContributionsScreenState
    extends ConsumerState<FuneralContributionsScreen> {
  int _visibleCount = 20;

  @override
  Widget build(BuildContext context) {
    final history = ref.watch(funeralContributionsProvider);
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(
        leading:
            const ConsumerBackButton(fallbackLocation: '/services/funeral'),
        title: const Text('My Contributions'),
      ),
      body: history.when(
        loading: () => const _SupportLoadingView(),
        error: (error, _) => _SupportErrorView(
          onRetry: () {
            FeatureReadCache.instance.invalidateTag('funeral');
            ref.invalidate(funeralContributionsProvider);
          },
        ),
        data: (items) {
          final confirmed =
              items.where((item) => item.status == 'confirmed').toList();
          final total =
              confirmed.fold<int>(0, (sum, item) => sum + item.amountMinor);
          final visible = items.take(_visibleCount).toList();
          return RefreshIndicator(
            onRefresh: () {
              FeatureReadCache.instance.invalidateTag('funeral');
              return ref.refresh(funeralContributionsProvider.future);
            },
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(18, 8, 18, 28),
              children: [
                Text('A clear record of your community giving',
                    style: theme.textTheme.bodyMedium
                        ?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                const SizedBox(height: 14),
                _ContributionHistorySummary(
                  totalMinor: total,
                  currencyCode: confirmed.firstOrNull?.currencyCode ?? 'BWP',
                  contributionCount: confirmed.length,
                ),
                const SizedBox(height: 20),
                Text('All time', style: theme.textTheme.titleMedium),
                const SizedBox(height: 8),
                if (items.isEmpty)
                  const _SupportEmptyView(filtered: false, contributions: true)
                else ...[
                  for (final item in visible)
                    _ContributionHistoryRow(
                      item: item,
                      onReceipt: item.receiptAvailable
                          ? () => context
                              .push('/activity/${item.paymentIntentId}/receipt')
                          : null,
                    ),
                  if (_visibleCount < items.length)
                    Center(
                      child: TextButton(
                        onPressed: () => setState(() => _visibleCount += 20),
                        child: const Text('Show more'),
                      ),
                    ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

class _ContributionHistorySummary extends StatelessWidget {
  const _ContributionHistorySummary({
    required this.totalMinor,
    required this.currencyCode,
    required this.contributionCount,
  });

  final int totalMinor;
  final String currencyCode;
  final int contributionCount;

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    return Card(
      elevation: 0,
      color: colors.primaryContainer,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Confirmed contributions',
              style: Theme.of(context).textTheme.labelLarge),
          const SizedBox(height: 4),
          Text(_formatAmount(totalMinor, currencyCode),
              style: Theme.of(context)
                  .textTheme
                  .headlineSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(
                child: _SummaryMetric(
                    label: 'Confirmed contributions',
                    value: '$contributionCount')),
          ]),
        ]),
      ),
    );
  }
}

class _SummaryMetric extends StatelessWidget {
  const _SummaryMetric({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(value,
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w700)),
          Text(label, style: Theme.of(context).textTheme.bodySmall),
        ],
      );
}

class _ContributionHistoryRow extends StatelessWidget {
  const _ContributionHistoryRow({required this.item, this.onReceipt});
  final FuneralContributionItem item;
  final VoidCallback? onReceipt;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
                color: theme.colorScheme.surfaceContainerHighest,
                borderRadius: BorderRadius.circular(12)),
            child: const Icon(Icons.volunteer_activism_outlined, size: 21),
          ),
          const SizedBox(width: 12),
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text(item.title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleSmall
                        ?.copyWith(fontWeight: FontWeight.w700)),
                if (item.communityName.isNotEmpty) ...[
                  const SizedBox(height: 2),
                  Text(item.communityName, style: theme.textTheme.bodySmall),
                ],
                const SizedBox(height: 4),
                Text(
                    DateFormat.yMMMd()
                        .add_jm()
                        .format(item.paymentDate.toLocal()),
                    style: theme.textTheme.bodySmall
                        ?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                const SizedBox(height: 2),
                Text('Ref ${item.shortReference}',
                    style: theme.textTheme.labelSmall
                        ?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
              ])),
          const SizedBox(width: 10),
          Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Text(_formatAmount(item.amountMinor, item.currencyCode),
                style: theme.textTheme.labelLarge
                    ?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 5),
            _HistoryStatusBadge(status: item.status),
          ]),
        ]),
        if (onReceipt != null)
          Align(
            alignment: Alignment.centerRight,
            child: TextButton.icon(
              onPressed: onReceipt,
              icon: const Icon(Icons.receipt_long_outlined, size: 18),
              label: const Text('View receipt'),
            ),
          ),
        const Divider(height: 12),
      ]),
    );
  }
}

class _FuneralOverviewCard extends StatelessWidget {
  const _FuneralOverviewCard({
    required this.onOpenCases,
    required this.onContributions,
  });

  final VoidCallback onOpenCases;
  final VoidCallback onContributions;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: AppColors.funeralAccent.withValues(alpha: .09),
          ),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: AppColors.funeralAccent.withValues(alpha: .14),
                borderRadius: BorderRadius.circular(13),
              ),
              child: const Icon(Icons.local_florist_outlined,
                  color: AppColors.funeralAccent),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Support families in your community',
                        style: theme.textTheme.titleSmall),
                    const SizedBox(height: 4),
                    Text(
                      'Review an active collection and contribute through an available payment method.',
                      style: theme.textTheme.bodySmall
                          ?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                    ),
                  ]),
            ),
          ]),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
          child: Row(children: [
            Expanded(
              child: OutlinedButton.icon(
                onPressed: onOpenCases,
                icon: const Icon(Icons.volunteer_activism_outlined, size: 18),
                label: const Text('Open cases'),
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: OutlinedButton.icon(
                onPressed: onContributions,
                icon: const Icon(Icons.receipt_long_outlined, size: 18),
                label: const Text('My contributions'),
              ),
            ),
          ]),
        ),
        Theme(
          data: theme.copyWith(dividerColor: Colors.transparent),
          child: ExpansionTile(
            dense: true,
            leading: const Icon(Icons.info_outline_rounded),
            title: const Text('How it works'),
            childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            children: [
              Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  'Choose an open case to review its community, purpose and required household contribution. Pay only when the case is active and marked due. Confirmed contributions appear in My Contributions.',
                  style: theme.textTheme.bodySmall
                      ?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                ),
              ),
            ],
          ),
        ),
      ]),
    );
  }
}

class _ContributionCaseCard extends StatelessWidget {
  const _ContributionCaseCard({required this.item, required this.onOpen});
  final FuneralObligationItem item;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final highlighted = item.isPayable;
    final statusText = item.isFulfilled
        ? 'Paid${item.isCaseCompleted ? ', case completed' : ''}'
        : item.isCaseCompleted
            ? 'Case completed'
            : item.isInReview
                ? 'Under review'
                : item.isProcessing
                    ? 'Processing'
                    : 'Due';
    return Material(
      color: highlighted
          ? theme.colorScheme.primaryContainer.withValues(alpha: .42)
          : theme.colorScheme.surface,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        onTap: onOpen,
        borderRadius: BorderRadius.circular(18),
        child: Container(
          padding: const EdgeInsets.all(15),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
                color: highlighted
                    ? theme.colorScheme.primary.withValues(alpha: .22)
                    : AppColors.outline),
          ),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(
                  child: Text(item.collectionPurpose,
                      maxLines: 3,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall
                          ?.copyWith(fontWeight: FontWeight.w700))),
              const SizedBox(width: 8),
              _SupportStatusBadge(item: item),
            ]),
            const SizedBox(height: 8),
            Text('${item.organisationName} · ${item.communityName}',
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodySmall
                    ?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
            const SizedBox(height: 6),
            Row(children: [
              Icon(Icons.tag_rounded,
                  size: 15, color: theme.colorScheme.onSurfaceVariant),
              const SizedBox(width: 4),
              Expanded(
                  child: Text('Case ${_shortId(item.collectionId)}',
                      style: theme.textTheme.labelSmall?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant))),
              Text(_formatAmount(item.amountMinor, item.currencyCode),
                  style: theme.textTheme.titleSmall
                      ?.copyWith(fontWeight: FontWeight.w700)),
            ]),
            if (item.isPayable) ...[
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: onOpen,
                  child: Text(
                      'Contribute ${_formatAmount(item.amountMinor, item.currencyCode)}'),
                ),
              ),
            ] else if (item.isCaseCompleted) ...[
              const SizedBox(height: 5),
              Text('This case is closed to new contributions.',
                  style: theme.textTheme.bodySmall
                      ?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
            ],
            Semantics(
                label: 'Contribution status: $statusText',
                child: const SizedBox.shrink()),
          ]),
        ),
      ),
    );
  }
}

class _SupportSummaryBanner extends StatelessWidget {
  const _SupportSummaryBanner(
      {required this.dueCount,
      required this.dueByCurrency,
      this.walletBalance,
      this.walletCurrency});
  final int dueCount;
  final Map<String, int> dueByCurrency;
  final int? walletBalance;
  final String? walletCurrency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
          color: theme.colorScheme.primaryContainer,
          borderRadius: BorderRadius.circular(20)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(
            '$dueCount ${dueCount == 1 ? 'contribution' : 'contributions'} due',
            style: theme.textTheme.titleSmall),
        const SizedBox(height: 2),
        if (dueByCurrency.isEmpty)
          Text(_formatAmount(0, 'BWP'),
              style: theme.textTheme.headlineSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
        for (final entry in dueByCurrency.entries)
          Text(_formatAmount(entry.value, entry.key),
              style: theme.textTheme.headlineSmall
                  ?.copyWith(fontWeight: FontWeight.w700)),
        if (walletBalance != null && walletCurrency != null) ...[
          const SizedBox(height: 12),
          Divider(
              color:
                  theme.colorScheme.onPrimaryContainer.withValues(alpha: .18),
              height: 1),
          const SizedBox(height: 10),
          Row(children: [
            const Icon(Icons.account_balance_wallet_outlined, size: 18),
            const SizedBox(width: 8),
            const Expanded(child: Text('OleKard Wallet balance')),
            Text(_formatAmount(walletBalance!, walletCurrency!),
                style: theme.textTheme.labelLarge
                    ?.copyWith(fontWeight: FontWeight.w700)),
          ]),
        ],
      ]),
    );
  }
}

class _SupportFilterChip extends StatelessWidget {
  const _SupportFilterChip(
      {required this.label, required this.selected, required this.onTap});
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => ChoiceChip(
      label: Text(label), selected: selected, onSelected: (_) => onTap());
}

class _SupportStatusBadge extends StatelessWidget {
  const _SupportStatusBadge({required this.item});
  final FuneralObligationItem item;

  @override
  Widget build(BuildContext context) {
    final semantic = Theme.of(context).extension<OkThemeExtension>()!;
    final statuses = <(String, Color, Color)>[];
    if (item.isFulfilled) {
      statuses.add(('Paid', semantic.successBg, semantic.successFg));
    }
    if (item.isCaseCompleted) {
      statuses.add(('Case completed', semantic.infoBg, semantic.infoFg));
    }
    if (statuses.isEmpty) {
      statuses.add(item.isInReview
          ? ('Under review', semantic.warningBg, semantic.warningFg)
          : item.isProcessing
              ? ('Processing', semantic.infoBg, semantic.infoFg)
              : ('Due', semantic.warningBg, semantic.warningFg));
    }
    return Wrap(
      spacing: 6,
      runSpacing: 6,
      children: [
        for (final status in statuses)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
            decoration: BoxDecoration(
                color: status.$2, borderRadius: BorderRadius.circular(20)),
            child: Text(status.$1,
                style: Theme.of(context)
                    .textTheme
                    .labelSmall
                    ?.copyWith(color: status.$3, fontWeight: FontWeight.w700)),
          ),
      ],
    );
  }
}

class _HistoryStatusBadge extends StatelessWidget {
  const _HistoryStatusBadge({required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    final semantic = Theme.of(context).extension<OkThemeExtension>()!;
    final mapped = switch (status) {
      'confirmed' => ('Paid', semantic.successBg, semantic.successFg),
      'failed' || 'cancelled' => (
          'Not completed',
          semantic.warningBg,
          semantic.warningFg
        ),
      'refunded' => ('Refunded', semantic.infoBg, semantic.infoFg),
      'refund_pending' => (
          'Refund pending',
          semantic.warningBg,
          semantic.warningFg
        ),
      _ => ('Processing', semantic.infoBg, semantic.infoFg),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
          color: mapped.$2, borderRadius: BorderRadius.circular(20)),
      child: Text(mapped.$1,
          style: Theme.of(context)
              .textTheme
              .labelSmall
              ?.copyWith(color: mapped.$3, fontWeight: FontWeight.w700)),
    );
  }
}

class _CaseDetailRow extends StatelessWidget {
  const _CaseDetailRow({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) =>
      Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label,
            style: Theme.of(context).textTheme.labelSmall?.copyWith(
                color: AppColors.textSecondary)),
        const SizedBox(height: 3),
        Text(value, style: Theme.of(context).textTheme.bodyMedium),
      ]);
}

class _SupportLoadingView extends StatelessWidget {
  const _SupportLoadingView();
  @override
  Widget build(BuildContext context) => const ConsumerLoadingView(
        title: 'Please wait…',
        message: 'We’re loading your community support information.',
      );
}

class _SupportErrorView extends StatelessWidget {
  const _SupportErrorView({required this.onRetry});
  final VoidCallback onRetry;
  @override
  Widget build(BuildContext context) => ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 60),
        children: [
          Icon(Icons.cloud_off_outlined,
              size: 42, color: AppColors.textSecondary),
          const SizedBox(height: 14),
          Text('Community support is unavailable right now',
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          Text('Please check your connection and try again.',
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodyMedium),
          const SizedBox(height: 16),
          Center(
              child: OutlinedButton.icon(
                  onPressed: onRetry,
                  icon: const Icon(Icons.refresh_rounded),
                  label: const Text('Try again'))),
        ],
      );
}

class _SupportEmptyView extends StatelessWidget {
  const _SupportEmptyView({required this.filtered, this.contributions = false});
  final bool filtered;
  final bool contributions;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 42, horizontal: 18),
        child: Column(children: [
          Icon(
              contributions
                  ? Icons.volunteer_activism_outlined
                  : Icons.groups_outlined,
              size: 42,
              color: AppColors.textSecondary),
          const SizedBox(height: 12),
          Text(
            contributions
                ? 'No contributions yet'
                : filtered
                    ? 'No cases match this filter'
                    : 'No community support requests yet',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.titleSmall,
          ),
          const SizedBox(height: 4),
          Text(
            contributions
                ? 'Your confirmed and pending contributions will appear here.'
                : 'New requests for your household will appear here when available.',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: AppColors.textSecondary),
          ),
        ]),
      );
}

String _formatAmount(int minor, String currency) =>
    '$currency ${NumberFormat('#,##0.00').format(minor / 100)}';

String _shortId(String id) => id.isEmpty
    ? '—'
    : id.substring(0, id.length < 8 ? id.length : 8).toUpperCase();

class FuneralContributionPaymentSheet extends StatefulWidget {
  const FuneralContributionPaymentSheet({
    required this.item,
    required this.dio,
    this.purposeType = 'funeral_contribution',
    super.key,
  });

  final FuneralObligationItem item;
  final Dio dio;
  final String purposeType;

  @override
  State<FuneralContributionPaymentSheet> createState() =>
      _FuneralContributionPaymentSheetState();
}

class _FuneralContributionPaymentSheetState
    extends State<FuneralContributionPaymentSheet> with WidgetsBindingObserver {
  final _uuid = const Uuid();
  List<Map<String, dynamic>> _options = [];
  String? _selectedProviderAccountId;
  String? _paymentIntentId;
  Map<String, dynamic>? _attempt;
  String? _error;
  bool _loading = true;
  bool _busy = false;
  bool _refreshing = false;
  bool _succeeded = false;
  bool _obligationRecorded = false;
  bool _intentExpired = false;
  Timer? _statusTimer;
  late String _intentIdempotencyKey;
  late String _attemptIdempotencyKey;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _intentIdempotencyKey = _uuid.v4();
    _attemptIdempotencyKey = _uuid.v4();
    unawaited(_loadOptions());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _statusTimer?.cancel();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _paymentIntentId != null) {
      unawaited(_refreshStatus());
    }
  }

  Map<String, dynamic> _responseData(Response<Object?> response) {
    final body = response.data;
    if (body is Map<String, dynamic> && body['data'] is Map<String, dynamic>) {
      return body['data'] as Map<String, dynamic>;
    }
    throw const FormatException('Unexpected payment response.');
  }

  String _readError(Object error, String fallback) {
    if (error is DioException) {
      final body = error.response?.data;
      if (body is Map) {
        final errorObject = body['error'];
        if (errorObject is Map && errorObject['message'] is String) {
          return errorObject['message'] as String;
        }
        if (body['message'] is String) return body['message'] as String;
        if (body['error'] is String) return body['error'] as String;
        final details = errorObject is Map ? errorObject['details'] : null;
        if (details is List && details.isNotEmpty && details.first is Map) {
          final message = (details.first as Map)['message'];
          if (message is String) return message;
        }
      }
    }
    return fallback;
  }

  Future<void> _loadOptions() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await widget.dio.get<Object?>(
        '/api/v1/payment/options',
        queryParameters: {
          'purpose_type': widget.purposeType,
          'purpose_reference': widget.item.id,
          'module_key': 'funeral_contribution',
          'currency': widget.item.currencyCode,
          'amount': widget.item.amountMinor,
          'organisation_id': widget.item.organisationId,
        },
      );
      final body = response.data as Map<String, dynamic>;
      final options = (body['data'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .where((option) =>
              (option['provider_account_id'] as String? ?? '').isNotEmpty)
          .toList();
      final defaultOption =
          options.where((option) => option['is_default'] == true).firstOrNull;
      final eligibleOptions = options.where(_isOptionEligible).toList();
      final preferredOption =
          defaultOption != null && _isOptionEligible(defaultOption)
              ? defaultOption
              : eligibleOptions.firstOrNull ?? defaultOption;
      if (!mounted) return;
      setState(() {
        _options = options;
        _selectedProviderAccountId =
            preferredOption?['provider_account_id'] as String? ??
                options.firstOrNull?['provider_account_id'] as String?;
      });
    } catch (error) {
      if (mounted) {
        setState(() => _error =
            _readError(error, 'Could not load bank or card payment methods.'));
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Map<String, dynamic>? get _selectedOption => _options
      .where((option) =>
          option['provider_account_id'] == _selectedProviderAccountId)
      .firstOrNull;

  bool _isOptionEligible(Map<String, dynamic> option) {
    final restrictions = option['availability'] is Map
        ? (option['availability'] as Map)['restrictions']
        : null;
    if (restrictions is List && restrictions.isNotEmpty) return false;
    if (option['is_wallet'] != true) return true;
    if (option['has_sufficient_balance'] == true) return true;
    final rawBalance = option['wallet_balance_minor'];
    final balance =
        rawBalance is num ? rawBalance.toInt() : int.tryParse('$rawBalance');
    return balance != null && balance >= widget.item.amountMinor;
  }

  Future<void> _pay() async {
    final option = _selectedOption;
    final providerCode = option?['provider_code']?.toString();
    final providerAccountId = option?['provider_account_id']?.toString();
    if (option == null || providerCode == null || providerAccountId == null)
      return;
    if (widget.item.organisationId.isEmpty) {
      setState(() => _error =
          'This collection is missing its organisation payment scope. Please refresh or contact support.');
      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (_paymentIntentId == null) {
        final intentResponse = await widget.dio.post<Object?>(
          '/api/v1/payment/intents',
          data: {
            'purpose_type': widget.purposeType,
            'purpose_reference': widget.item.id,
            'organisation_id': widget.item.organisationId,
            'currency_code': widget.item.currencyCode,
          },
          options: Options(headers: {'Idempotency-Key': _intentIdempotencyKey}),
        );
        final intent = _responseData(intentResponse);
        _paymentIntentId =
            (intent['id'] ?? intent['payment_intent_id'])?.toString();
      }
      final intentId = _paymentIntentId;
      if (intentId == null || intentId.isEmpty) {
        throw const FormatException('Payment intent was not returned.');
      }

      final attemptResponse = await widget.dio.post<Object?>(
        '/api/v1/payment/intents/$intentId/attempts',
        data: {
          'provider_code': providerCode,
          'provider_account_id': providerAccountId,
        },
        options: Options(headers: {'Idempotency-Key': _attemptIdempotencyKey}),
      );
      final attempt = _responseData(attemptResponse);
      if (!mounted) return;
      setState(() => _attempt = attempt);
      _startStatusPolling();

      final actionData = attempt['next_action_data'];
      final actionUrl = actionData is Map
          ? (actionData['url'] ?? actionData['redirect_url'])?.toString()
          : null;
      if (actionUrl != null) {
        final uri = Uri.tryParse(actionUrl);
        if (uri != null && (uri.scheme == 'https' || uri.scheme == 'http')) {
          final checkoutUri = !kIsWeb && uri.path == '/mock-bank/checkout'
              ? uri.replace(queryParameters: {
                  ...uri.queryParameters,
                  'return_to_app': '1',
                })
              : uri;
          await launchUrl(
            checkoutUri,
            mode: !kIsWeb && checkoutUri.queryParameters['return_to_app'] == '1'
                ? LaunchMode.inAppBrowserView
                : LaunchMode.platformDefault,
          );
        }
      }
    } catch (error) {
      if (mounted) {
        setState(
            () => _error = _readError(error, 'Payment could not be started.'));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _startStatusPolling() {
    _statusTimer?.cancel();
    _statusTimer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (!_refreshing && !_obligationRecorded && mounted) {
        unawaited(_refreshStatus());
      }
    });
  }

  Future<void> _refreshStatus() async {
    final intentId = _paymentIntentId;
    if (intentId == null || _refreshing) return;
    _refreshing = true;
    try {
      final response = await widget.dio.get<Object?>(
        '/api/v1/payment/intents/$intentId/status',
      );
      final status = _responseData(response);
      final latestAttempt = status['latest_attempt'];
      final statusName = status['status']?.toString().toLowerCase();
      if (!mounted) return;
      var obligationRecorded = false;
      if (statusName == 'succeeded') {
        final obligationsResponse = await widget.dio.get<Object?>(
            widget.purposeType == 'funeral_case_contribution'
                ? '/api/v1/community/funeral/my/case-contributions'
                : '/api/v1/community/funeral/my/obligations');
        final body = obligationsResponse.data;
        final rows = body is Map ? body['data'] : null;
        if (rows is List) {
          obligationRecorded = rows.whereType<Map>().any((row) =>
              (row['id'] == widget.item.id ||
                  row['payment_intent_id'] == intentId) &&
              (row['fulfilment_status'] == 'fulfilled' ||
                  row['status'] == 'confirmed'));
        }
      }
      if (!mounted) return;
      setState(() {
        if (latestAttempt is Map<String, dynamic>) {
          _attempt = {...?_attempt, ...latestAttempt};
        }
        _succeeded = statusName == 'succeeded';
        _obligationRecorded = obligationRecorded;
        _intentExpired =
            const {'failed', 'cancelled', 'expired'}.contains(statusName);
      });
      if (_obligationRecorded) {
        _statusTimer?.cancel();
        Navigator.of(context).pop(true);
      }
    } catch (error) {
      if (mounted)
        setState(() =>
            _error = _readError(error, 'Unable to refresh payment status.'));
    } finally {
      _refreshing = false;
    }
  }

  bool get _attemptFailed {
    final status = _attempt?['status']?.toString().toLowerCase();
    return status != null &&
        const {'failed', 'cancelled', 'canceled', 'declined', 'expired'}
            .contains(status);
  }

  // Unknown and timed-out attempts are deliberately treated as unresolved:
  // the provider may have accepted the payment even if the app has not yet
  // received confirmation. Do not let the customer switch providers or submit
  // a second attempt until the server reports a terminal outcome.
  bool get _attemptUnresolved =>
      _attempt != null &&
      !_intentExpired &&
      !_attemptFailed &&
      !_succeeded &&
      !_obligationRecorded;

  String _paymentAmount() =>
      '${widget.item.currencyCode} ${(widget.item.amountMinor / 100).toStringAsFixed(2)}';

  bool get _selectedIsWallet => _selectedOption?['is_wallet'] == true;

  int? get _selectedWalletBalance {
    final value = _selectedOption?['wallet_balance_minor'];
    return value is num ? value.toInt() : int.tryParse('$value');
  }

  bool get _selectedWalletHasFunds =>
      _selectedOption?['has_sufficient_balance'] == true ||
      (_selectedWalletBalance != null &&
          _selectedWalletBalance! >= widget.item.amountMinor);

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final canPay = !_busy &&
        !_succeeded &&
        !_attemptUnresolved &&
        !_loading &&
        _selectedOption != null &&
        (!_selectedIsWallet || _selectedWalletHasFunds);
    return SafeArea(
      top: false,
      child: FractionallySizedBox(
        heightFactor: .92,
        child: Material(
          color: colors.surface,
          clipBehavior: Clip.antiAlias,
          borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(18, 10, 10, 4),
                child: Row(children: [
                  const SizedBox(width: 42),
                  const Spacer(),
                  Text('Payment',
                      style: Theme.of(context)
                          .textTheme
                          .titleLarge
                          ?.copyWith(fontWeight: FontWeight.w700)),
                  const Spacer(),
                  IconButton(
                      tooltip: 'Close payment',
                      onPressed:
                          _busy ? null : () => Navigator.of(context).pop(false),
                      icon: const Icon(Icons.close_rounded)),
                ]),
              ),
              Expanded(
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(20, 8, 20, 16),
                  children: [
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(widget.item.organisationName,
                                style: Theme.of(context).textTheme.titleMedium),
                            const SizedBox(height: 4),
                            Text(widget.item.communityName),
                            const SizedBox(height: 10),
                            Text('Purpose',
                                style: Theme.of(context).textTheme.labelMedium),
                            Text(widget.item.collectionPurpose),
                            const SizedBox(height: 12),
                            Text(_paymentAmount(),
                                style:
                                    Theme.of(context).textTheme.headlineSmall),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(height: 20),
                    if (_succeeded && _obligationRecorded)
                      Card(
                        color: colors.primaryContainer,
                        child: ListTile(
                          leading:
                              Icon(Icons.check_circle, color: colors.primary),
                          title: const Text('Payment confirmed'),
                          subtitle: const Text(
                              'Your contribution has been recorded against this household.'),
                          trailing: TextButton(
                            onPressed: () => Navigator.of(context).pop(true),
                            child: const Text('Done'),
                          ),
                        ),
                      )
                    else if (_succeeded)
                      const Card(
                          child: ListTile(
                              leading: CircularProgressIndicator(),
                              title: Text('Payment received'),
                              subtitle: Text(
                                  'Waiting for the funeral contribution record to confirm. This screen will update automatically.')))
                    else ...[
                      Text('Payment method',
                          style: Theme.of(context).textTheme.titleMedium),
                      const SizedBox(height: 8),
                      if (_loading)
                        const Center(child: CircularProgressIndicator())
                      else if (_options.isEmpty)
                        Card(
                          child: Padding(
                            padding: const EdgeInsets.all(16),
                            child: Column(
                              children: [
                                const Text(
                                    'No payment method is available for this contribution yet.'),
                                const SizedBox(height: 8),
                                OutlinedButton.icon(
                                  onPressed: _loadOptions,
                                  icon: const Icon(Icons.refresh),
                                  label: const Text('Try again'),
                                ),
                              ],
                            ),
                          ),
                        )
                      else
                        ..._options.map((option) {
                          final accountId =
                              option['provider_account_id'].toString();
                          final restrictions = option['availability'] is Map
                              ? (option['availability'] as Map)['restrictions']
                              : null;
                          final disabled =
                              restrictions is List && restrictions.isNotEmpty;
                          final label = (option['display_label'] ??
                                  option['display_name'] ??
                                  'Payment provider')
                              .toString();
                          final isWallet = option['is_wallet'] == true;
                          final walletBalance = option['wallet_balance_minor'];
                          final balance = walletBalance is num
                              ? walletBalance.toInt()
                              : int.tryParse('$walletBalance');
                          final enough =
                              option['has_sufficient_balance'] == true ||
                                  (balance != null &&
                                      balance >= widget.item.amountMinor);
                          final description = isWallet && walletBalance is num
                              ? '${enough ? 'Balance' : 'Insufficient wallet balance · Balance'} ${_formatAmount(walletBalance.toInt(), widget.item.currencyCode)}'
                              : option['display_description']?.toString();
                          final unavailable = disabled || (isWallet && !enough);
                          return Card(
                            child: RadioListTile<String>(
                              value: accountId,
                              groupValue: _selectedProviderAccountId,
                              onChanged: _busy ||
                                      _attemptUnresolved ||
                                      unavailable
                                  ? null
                                  : (value) => setState(
                                      () => _selectedProviderAccountId = value),
                              secondary: Icon(_paymentIcon(option)),
                              title: Text(label),
                              subtitle:
                                  description == null || description.isEmpty
                                      ? null
                                      : Text(description),
                            ),
                          );
                        }),
                      if (_attempt != null)
                        Card(
                          color: colors.secondaryContainer,
                          child: ListTile(
                            leading: const Icon(Icons.hourglass_top),
                            title: Text(_intentExpired
                                ? 'Payment session ended'
                                : _attemptFailed
                                    ? 'Payment was not completed'
                                    : 'Waiting for payment confirmation'),
                            subtitle: Text(_intentExpired
                                ? 'This payment attempt is closed. You can start a new contribution payment.'
                                : _attemptFailed
                                    ? 'Select a payment method and retry.'
                                    : 'Return to this screen after paying. Status refreshes automatically.'),
                            trailing: IconButton(
                              tooltip: 'Refresh status',
                              onPressed: _refreshing ? null : _refreshStatus,
                              icon: const Icon(Icons.refresh),
                            ),
                          ),
                        ),
                      const SizedBox(height: 12),
                    ],
                    if (_busy) ...[
                      const SizedBox(height: 12),
                      const LinearProgressIndicator(),
                    ],
                    if (_error != null) ...[
                      const SizedBox(height: 12),
                      Text(_error!, style: TextStyle(color: colors.error)),
                    ],
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 14),
                child: Row(children: [
                  Expanded(
                      child: OutlinedButton(
                          onPressed: _busy
                              ? null
                              : () => Navigator.of(context).pop(false),
                          child: const Text('Cancel'))),
                  const SizedBox(width: 12),
                  Expanded(
                      child: FilledButton.icon(
                    onPressed: canPay
                        ? () {
                            if (_intentExpired) {
                              _paymentIntentId = null;
                              _attempt = null;
                              _intentIdempotencyKey = _uuid.v4();
                              _attemptIdempotencyKey = _uuid.v4();
                              _intentExpired = false;
                            } else if (_attemptFailed) {
                              _attemptIdempotencyKey = _uuid.v4();
                            }
                            unawaited(_pay());
                          }
                        : null,
                    icon: _busy
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(strokeWidth: 2))
                        : const Icon(Icons.lock_outline),
                    label: Text(_busy
                        ? 'Processing'
                        : _attemptUnresolved
                            ? 'Waiting for payment'
                            : 'Pay Now'),
                  )),
                ]),
              ),
            ],
          ),
        ),
      ),
    );
  }

  IconData _paymentIcon(Map<String, dynamic> option) {
    if (option['is_wallet'] == true)
      return Icons.account_balance_wallet_outlined;
    final method = option['payment_method']?.toString().toLowerCase() ?? '';
    final instruments =
        (option['eligible_instrument_types'] as List<dynamic>? ?? const [])
            .map((value) => value.toString().toLowerCase());
    if (method.contains('card') ||
        instruments.any((value) => value.contains('card'))) {
      return Icons.credit_card_outlined;
    }
    if (method.contains('bank') ||
        instruments.any((value) => value.contains('bank'))) {
      return Icons.account_balance_outlined;
    }
    return Icons.payment_outlined;
  }
}
