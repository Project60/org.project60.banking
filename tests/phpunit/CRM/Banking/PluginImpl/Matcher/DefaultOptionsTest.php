<?php
declare(strict_types = 1);

/**
 * @covers CRM_Banking_PluginImpl_Matcher_DefaultOptions
 *
 * @group headless
 */
final class CRM_Banking_PluginImpl_Matcher_DefaultOptionsTest extends CRM_Banking_TestBase {

  public function testManualWithMissingContribution(): void {
    CRM_Core_Session::singleton()->getStatus(TRUE);

    [$result, $transaction] = $this->executeManual([999999999]);

    static::assertNull($result);
    static::assertSame('new', $this->getStatusName($transaction));
    $messages = array_column(CRM_Core_Session::singleton()->getStatus(TRUE), 'text');
    static::assertContains("Couldn't find contribution #999999999", $messages);
  }

  public function testManualProcessesRemainingContributions(): void {
    $contactId = $this->createContact();
    $contributionId = (int) $this->createContribution([
      'contact_id' => $contactId,
      'contribution_status_id' => 'Pending',
    ])['id'];

    [$result, $transaction] = $this->executeManual([999999999, $contributionId]);

    static::assertTrue($result);
    static::assertSame('processed', $this->getStatusName($transaction));
    static::assertSame('Completed', \Civi\Api4\Contribution::get(FALSE)
      ->addSelect('contribution_status_id:name')
      ->addWhere('id', '=', $contributionId)
      ->execute()->single()['contribution_status_id:name']);
  }

  /**
   * @param list<int> $contributionIds
   *
   * @return array{bool|null, CRM_Banking_BAO_BankTransaction}
   */
  private function executeManual(array $contributionIds): array {
    $plugin = new CRM_Banking_BAO_PluginInstance();
    $plugin->weight = 1;
    $plugin->name = 'Test default options';
    // @phpstan-ignore assign.propertyType
    $plugin->config = json_encode(['manual_enabled' => TRUE]);
    $matcher = new CRM_Banking_PluginImpl_Matcher_DefaultOptions($plugin);

    $transaction = new CRM_Banking_BAO_BankTransaction();
    $transaction->get('id', (string) $this->createTransaction());
    $suggestion = new CRM_Banking_Matcher_Suggestion($matcher, $transaction);
    $suggestion->setId('manual');
    $suggestion->setParameter('contribution_ids', $contributionIds);

    return [$matcher->execute($suggestion, $transaction), $transaction];
  }

  private function getStatusName(CRM_Banking_BAO_BankTransaction $transaction): string {
    $name = \Civi\Api4\OptionValue::get(FALSE)
      ->addSelect('name')
      ->addWhere('id', '=', $this->getTransaction((int) $transaction->id)['status_id'])
      ->execute()->single()['name'];
    static::assertIsString($name);

    return strtolower($name);
  }

}
