<?php declare(strict_types=1);

namespace App\Tests\Integration\Sales\Infrastructure;

use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Infrastructure\ReadModel\DbalDealReadModel;
use App\Sales\Infrastructure\Search\DealDocumentRefused;
use App\Sales\Infrastructure\Search\DealIndex;
use App\Sales\Infrastructure\Search\DealSearchCall;
use App\Sales\Infrastructure\Search\DealSearchUnavailable;
use App\Sales\Infrastructure\Search\ElasticsearchDealListing;
use App\Sales\Infrastructure\Search\SearchFirstDealReadModel;
use App\Tests\Support\Elasticsearch\ScriptedHttpClient;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\StoresDealsAndProjectsThem;
use App\Tests\Support\Sales\TheDealsIndex;
use App\Tests\Support\SharedKernelTestCase;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

final class DealSearchCallTest extends SharedKernelTestCase
{
    use RollsBackTransaction;
    use StoresDealsAndProjectsThem;
    use TheDealsIndex;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideAnswersThatMeanTheIndexIsAway(): iterable
    {
        yield 'an internal error' => [500, 'exception'];
        yield 'a bad gateway' => [502, 'exception'];
        yield 'a service that is unavailable' => [503, 'exception'];
        yield 'too many requests' => [429, 'es_rejected_execution_exception'];
        yield 'a missing index' => [404, 'index_not_found_exception'];
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideAnswersThatRefuseTheRequest(): iterable
    {
        yield 'a bad request' => [400, 'parsing_exception'];
        yield 'a forbidden request' => [403, 'security_exception'];
        yield 'a missing document' => [404, 'document_missing_exception'];
        yield 'a conflict' => [409, 'version_conflict_engine_exception'];
    }

    #[DataProvider('provideAnswersThatMeanTheIndexIsAway')]
    public function test_an_answer_that_means_the_index_is_away_is_a_recoverable_failure(int $status, string $errorType): void
    {
        $client = $this->clientAnswering(ScriptedHttpClient::answering($status, $errorType));

        $this->expectException(DealSearchUnavailable::class);

        DealSearchCall::run(fn (): mixed => $client->info());
    }

    #[DataProvider('provideAnswersThatRefuseTheRequest')]
    public function test_any_other_refusal_is_a_refused_document_with_its_status_and_error_type(int $status, string $errorType): void
    {
        $client = $this->clientAnswering(ScriptedHttpClient::answering($status, $errorType));

        try {
            DealSearchCall::run(fn (): mixed => $client->info());
            self::fail('The call should have been refused.');
        } catch (DealDocumentRefused $refused) {
            self::assertSame($status, $refused->status);
            self::assertSame($errorType, $refused->errorType);
        }
    }

    #[DataProvider('provideAnswersThatMeanTheIndexIsAway')]
    public function test_the_list_falls_back_to_postgresql_when_the_index_is_away(int $status, string $errorType): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $readModel = $this->readModelOver($this->clientAnswering(ScriptedHttpClient::answering($status, $errorType)));

        self::assertSame(1, $readModel->list(new ListDeals())->total);
    }

    #[DataProvider('provideAnswersThatRefuseTheRequest')]
    public function test_the_list_does_not_fall_back_when_the_index_refuses_the_search(int $status, string $errorType): void
    {
        $this->storeInPostgres(DealMother::inDiscovery());
        $readModel = $this->readModelOver($this->clientAnswering(ScriptedHttpClient::answering($status, $errorType)));

        $this->expectException(DealDocumentRefused::class);

        $readModel->list(new ListDeals());
    }

    private function clientAnswering(ResponseInterface $answer): Client
    {
        return ClientBuilder::create()
            ->setHosts(['http://elasticsearch.invalid:9200'])
            ->setHttpClient(new ScriptedHttpClient([$answer]))
            ->build();
    }

    private function readModelOver(Client $client): SearchFirstDealReadModel
    {
        return new SearchFirstDealReadModel(
            new DbalDealReadModel($this->connection()),
            new ElasticsearchDealListing($client, new DealIndex('crm_test_sales_deals')),
            new RecordingLogger(),
        );
    }
}
