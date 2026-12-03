import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/modules/services/presentation/screens/funeral_assistance_screen.dart';

FuneralObligationItem _item({
  String status = 'unpaid',
  String fulfilment = 'pending',
  String collection = 'active',
}) =>
    FuneralObligationItem(
      id: 'obligation-1',
      collectionId: 'collection-1',
      organisationId: 'organisation-1',
      organisationName: 'Demo Community Organisation',
      communityName: 'Demo Ward',
      collectionPurpose: 'Funeral support for a member family',
      amountMinor: 2000,
      currencyCode: 'BWP',
      status: status,
      fulfilmentStatus: fulfilment,
      collectionStatus: collection,
    );

void main() {
  group('FuneralObligationItem', () {
    test('allows contribution only for an active unpaid obligation', () {
      expect(_item().isPayable, isTrue);
      expect(_item(collection: 'closed').isPayable, isFalse);
      expect(_item(status: 'confirmed', fulfilment: 'fulfilled').isPayable,
          isFalse);
    });

    test('recognises paid and completed states independently', () {
      final paidAndClosed = _item(
        status: 'confirmed',
        fulfilment: 'fulfilled',
        collection: 'closed',
      );
      expect(paidAndClosed.isFulfilled, isTrue);
      expect(paidAndClosed.isCaseCompleted, isTrue);
    });

    test('recognises review and processing states', () {
      expect(_item(status: 'late_review').isInReview, isTrue);
      expect(_item(status: 'processing').isProcessing, isTrue);
    });
  });
}
