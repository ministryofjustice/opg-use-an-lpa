<?php

declare(strict_types=1);

namespace BehatTest\Context\UI;

use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use BehatTest\Context\ActorContextTrait as ActorContext;
use BehatTest\Context\BaseUiContextTrait;
use BehatTest\Context\ContextUtilities;
use DateTime;
use Fig\Http\Message\StatusCodeInterface;
use PHPUnit\Framework\Assert;

/**
 * @psalm-ignore UndefinedThisPropertyFetch
 * @psalm-ignore UndefinedThisPropertyAssignment
 */
class RequestActivationKeyContext implements Context
{
    use ActorContext;
    use BaseUiContextTrait;

    private const string ADD_OLDER_LPA_VALIDATE = 'AddOlderLpa::validate';
    private const string ADD_OLDER_LPA_CONFIRM  = 'AddOlderLpa::confirm';
    private const string CLEANSE_LPA_CLEANSE    = 'CleanseLpa::cleanse';

    private mixed $lpa                = null;
    private string $userLpaActorToken = '';
    private int $actorId              = 0;
    private string $actorUId          = '';
    private mixed $lpaData            = null;
    private ?string $activationCode   = null;
    private string $codeCreatedDate   = '';
    private string $live_in_uk        = '';

    private function iAmToldThatIHaveAlreadyRequestedAnActivationKeyForThisLPA(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertElementContainsText(
            'h1',
            $this->translatedText('request-activation-key.already-requested.heading-page', [], 'html'),
        );
    }

    #[Then('/^a letter is requested containing a one time use code$/')]
    #[Then('/^I am told my activation key is being sent$/')]
    public function aLetterIsRequestedContainingAOneTimeUseCode(): void
    {
        $this->ui->assertPageAddress('/lpa/confirm-activation-key-generation');
    }

    #[Given('/^I have reached the contact details page$/')]
    public function givenIHaveReachedTheContactDetailsPage(): void
    {
        $this->myLPAHasBeenFoundButMyDetailsDidNotMatch();
        $this->iHaveProvidedMyCurrentAddress();
        $this->iAmAskedForMyRoleOnTheLPA();
        $this->iConfirmThatIAmThe('Donor');
        $this->iAmAskedForTheAttorneyDetails();
        $this->iProvideTheAttorneyDetails();
    }

    #[Given('I already have a valid activation key for my LPA')]
    public function iAlreadyHaveAValidActivationKeyForMyLpa(): void
    {
        $this->activationCode  = 'ACTVATIONCOD';
        $this->codeCreatedDate = (new DateTime())->modify('-15 days')->format('Y-m-d');
    }

    #[Then('/^I am told I cannot request an activation key$/')]
    public function iAmToldICannotRequestAnActivationKey(): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-role');
        $this->assertPageContainsTranslatedText('request-activation-key.replacement-attorney.heading-page');
    }

    #[Then('/^I am asked for the attorney details$/')]
    public function iAmAskedForTheAttorneyDetails(): void
    {
        $this->ui->assertPageAddress('/lpa/add/attorney-details');
        $this->assertPageContainsTranslatedText('request-activation-key.attorney-details.heading-page');
    }

    #[When('/^I provide the attorney details$/')]
    public function iProvideTheAttorneyDetails(): void
    {
        $this->ui->assertPageAddress('/lpa/add/attorney-details');
        $this->ui->fillField('attorney_first_names', $this->lpa->attorneys[0]->firstname);
        $this->ui->fillField('attorney_last_name', $this->lpa->attorneys[0]->surname);

        $attorneyDob = new DateTime($this->lpa->attorneys[0]->dob);
        $this->ui->fillField('attorney_dob[day]', $attorneyDob->format('d'));
        $this->ui->fillField('attorney_dob[month]', $attorneyDob->format('m'));
        $this->ui->fillField('attorney_dob[year]', $attorneyDob->format('Y'));
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I am asked for my contact details$/')]
    public function iAmAskedForMyContactDetails(): void
    {
        $this->ui->assertPageAddress('/lpa/add/contact-details');
        $this->assertPageContainsTranslatedText('request-activation-key.contact-details.heading-page');
    }

    #[Then('/^I am asked to check my answers before requesting an activation key$/')]
    public function iAmAskedToCheckMyAnswersBeforeRequestingAnActivationKey(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('Check your answers');
        $this->ui->assertPageContainsText('700018506654');
        $this->ui->assertPageContainsText('The Attorney Person');
        $this->ui->assertPageContainsText('9 February 1998');
        $this->ui->assertPageContainsText('ABC123');
    }

    #[Given('/^I am on the check your answers page$/')]
    public function iAmAskedToCheckMyAnswers(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('Check your answers');
    }

    #[When('/^I request an activation key for an LPA$/')]
    public function iRequestAnActivationKey(): void
    {
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Postcode not supplied',
                        'details' => 'Postcode not supplied',
                        'data'    => [],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE,
            )
        );

        $this->iPressTheContinueButton();
    }

    #[When('/^I request an activation key for an LPA that already exists in my account$/')]
    public function iRequestAnActivationKeyThatAlreadyExists(): void
    {
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Bad request',
                        'details' => 'LPA already added',
                        'data'    => [
                            'donor'         => [
                                'uId'        => $this->lpa->donor->uId,
                                'firstnames' => sprintf(
                                    '%s %s',
                                    $this->lpa->donor->firstname,
                                    $this->lpa->donor->middlenames,
                                ),
                                'surname'    => $this->lpa->donor->surname,
                            ],
                            'caseSubtype'   => $this->lpa->caseSubtype,
                            'lpaActorToken' => $this->userLpaActorToken,
                        ],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE,
            )
        );
        $this->iPressTheContinueButton();
    }

    #[When('/^I request the activation key that was requested today again$/')]
    public function iRequestAnActivationKeyThatWasAlreadyRequestedToday(): void
    {
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Bad request',
                        'details' => 'Activation key already requested for LPA',
                        'data'    => [
                            'donor'                => [
                                'uId'        => '7000-0000-1234',
                                'firstnames' => 'Barry',
                                'surname'    => 'Barrington',
                            ],
                            'caseSubtype'          => 'hw',
                            'lpaActorToken'        => '539953cb-8d17-e134-f61b-599d819c8734',
                            'activationKeyDueDate' => (new DateTime())->modify('+14 days')->format('Y-m-d'),
                            'addedDate'            => (new DateTime())->format('Y-m-d'),
                        ],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE,
            )
        );

        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iRequestAnActivationKeyWithValidDetails();
        $this->iAmAskedToCheckMyAnswersBeforeRequestingAnActivationKey();
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->iPressTheContinueButton();
    }

    #[Then('/^I should be told that I have already requested an activation key for this LPA today$/')]
    public function iShouldBeToldThatIHaveAlreadyRequestedAnActivationKeyForThisLpaToday(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('You’ve already asked for an activation key for this LPA today');
    }

    #[Given('/^I request an activation key for an unregistered LPA$/')]
    public function iRequestAnActivationKeyForAnUnregisteredLPA(): void
    {
        // API call for getLpaById call happens inside of the check access codes handler
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Bad Request',
                        'details' => 'LPA status invalid',
                        'data'    => [],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );

        $this->iPressTheContinueButton();
    }

    private function iPressTheContinueButton(): void
    {
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I am asked to provide the donor\'s details to verify that I am the attorney$/')]
    public function iAmAskedToProvideTheDonorSDetailsToVerifyThatIAmTheAttorney(): void
    {
        $this->ui->assertPageAddress('/lpa/add/donor-details');
        $this->assertPageContainsTranslatedText('request-activation-key.donor-details.heading-page');
    }

    #[Given('/^I am asked for my role on the LPA$/')]
    public function iAmAskedForMyRoleOnTheLPA(): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-role');
        $this->assertPageContainsTranslatedText('request-activation-key.actor-role.heading-page', context: 'html');
    }

    #[Given('/^I do not provide any selections (.*) on the LPA$/')]
    public function iDoNotProvideAnySelectionsForMyRoleOnTheLPA($selection): void
    {
        if ($selection === 'for my role') {
            $this->ui->assertPageAddress('/lpa/add/actor-role');
            $this->ui->pressButton('Continue');
        } elseif ($selection === 'for current address') {
            $this->ui->assertPageAddress('/lpa/add/actor-address');
            $this->ui->pressButton('Continue');
        }
    }

    #[Then('/^I am informed that an LPA could not be found with these details$/')]
    public function iAmInformedThatAnLPACouldNotBeFoundWithTheseDetails(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertElementOnPage('h1[data-content-id="h.cannot-find-lpa"]');
    }

    #[Then('/^I am not shown a warning that my details must match the information on record$/')]
    public function iAmNotShownAWarningThatMyDetailsMustMatchTheInformationOnRecord(): void
    {
        $this->ui->assertPageNotContainsText(
            'These details must match the information we have about you on our records.'
        );
    }

    #[Given('/^I am on the ask for your date of birth page$/')]
    public function iAmOnTheAskForYourDateOfBirth(): void
    {
        $this->ui->visit('/lpa/request-code/lpa-reference-number');

        $this->ui->fillField('opg_reference_number', '700018506654');
        $this->ui->pressButton('Continue');

        $this->ui->assertPageAddress('/lpa/request-code/your-name');
        $this->ui->fillField('first_names', 'The Attorney');
        $this->ui->fillField('last_name', 'Person');
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I am on the do you live in the UK page$/')]
    public function iAmOnTheDoYouLiveInTheUKPage(): void
    {
        $this->ui->visit('/lpa/request-code/lpa-reference-number');

        $this->ui->fillField('opg_reference_number', '700018506654');
        $this->ui->pressButton('Continue');

        $this->ui->assertPageAddress('/lpa/request-code/your-name');
        $this->ui->fillField('first_names', 'The Attorney');
        $this->ui->fillField('last_name', 'Person');
        $this->ui->pressButton('Continue');

        $this->ui->assertPageAddress('/lpa/request-code/date-of-birth');
        $this->ui->fillField('dob[day]', 20);
        $this->ui->fillField('dob[month]', 06);
        $this->ui->fillField('dob[year]', 1995);
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I am on the ask for your name page$/')]
    public function iAmOnTheAskForYourNamePage(): void
    {
        $this->ui->visit('/lpa/request-code/lpa-reference-number');

        $this->ui->fillField('opg_reference_number', '700018506654');
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I am on the donor details page$/')]
    public function iAmOnTheDonorDetailsPage(): void
    {
        $this->myLPAHasBeenFoundButMyDetailsDidNotMatch();
        $this->iHaveProvidedMyCurrentAddress();
        $this->iConfirmThatIAmThe('Attorney');
        $this->ui->assertPageAddress('/lpa/add/donor-details');
    }

    #[Given('/^I am on the request an activation key page$/')]
    #[Given('/^I am on the add an older LPA page$/')]
    public function iAmOnTheRequestAnActivationKeyPage(): void
    {
        $this->ui->visit('/lpa/request-code/lpa-reference-number');
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
    }

    #[Then('/^I am redirected to the reference number page$/')]
    public function iAmRedirectedToTheActivationKeyPage(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
    }

    #[Then('/^I am taken back to the consent and check details page$/')]
    #[Then('/^I am told my activation key request has been received$/')]
    public function iAmTakenBackToTheConsentAndCheckDetailsPage(): void
    {
        $this->ui->assertPageAddress('/lpa/add/check-details-and-consent');
    }

    #[Then('/^I am taken back to the date of birth page where I can see my answers and change them$/')]
    public function iAmTakenBackToTheDateOfBirthPageWhereICanSeeMyAnswersAndChangeThem(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/date-of-birth');
        $this->ui->assertFieldContains('dob[day]', '09');
        $this->ui->assertFieldContains('dob[month]', '02');
        $this->ui->assertFieldContains('dob[year]', '1998');
    }

    #[Then('/^I am taken back to the postcode page where I can see my answers and change them$/')]
    public function iAmTakenBackToThePostcodePageWhereICanSeeMyAnswersAndChangeThem(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/postcode');
        $this->ui->assertFieldContains('postcode', 'ABC123');
    }

    #[Then('/^I am taken back to the postcode page$/')]
    public function iAmTakenBackToThePostcodePage(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/postcode');
    }

    #[Then('/^I am taken back to the reference number page where I can see my answer and change it$/')]
    public function iAmTakenBackToTheReferenceNumberPageWhereICanSeeMyAnswerAndChangeIt(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
        $this->ui->assertFieldContains('opg_reference_number', '700018506654');
    }

    #[Then('/^I am taken back to the your names page where I can see my answers and change them$/')]
    public function iAmTakenBackToTheYourNamesPageWhereICanSeeMyAnswersAndChangeThem(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/your-name');
        $this->ui->assertFieldContains('first_names', 'The Attorney');
        $this->ui->assertFieldContains('last_name', 'Person');
    }

    #[Then('I am told that I cannot request an activation key')]
    public function iAmToldThatICannotRequestAnActivationKey(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertElementContainsText('h1', 'We cannot send an activation key for that LPA');
    }

    #[Then('I am told that I have an activation key for this LPA and where to find it')]
    public function iAmToldThatIHaveAnActivationKeyForThisLpaAndWhereToFindIt(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertElementContainsText(
            'h1',
            $this->translatedText('request-activation-key.already-have-key.heading-page', [], 'html'),
        );
    }

    #[Then('/^I am told that I must enter a phone number or select that I cannot take calls$/')]
    public function iAmToldThatIMustEnterAPhoneNumberOrSelectThatICannotTakeCalls(): void
    {
        $this->ui->assertPageContainsText(
            'Either enter your phone number or check the box to say you cannot take calls'
        );
    }

    #[Then('/^I am asked to consent and confirm my details$/')]
    public function iAmAskedToConsentAndConfirmMyDetails(): void
    {
        $this->ui->assertPageAddress('/lpa/add/check-details-and-consent');
    }

    #[Given('/^I can see my address, attorney role, donor details and telephone number$/')]
    public function iCanSeeMyAddressAttorneyRoleDonorDetailsAndTelephoneNumber(): void
    {
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->town);
        $this->assertPageContainsTranslatedText('common.value-attorney');
        $this->ui->assertPageContainsText($this->lpa->donor->firstname . ' ' . $this->lpa->donor->surname);
        $this->ui->assertPageContainsText((new DateTime($this->lpa->donor->dob))->format('j F Y'));
        $this->ui->assertPageContainsText('0123456789');
    }

    #[Given('/^I can see my address, attorney role, donor details and that I have not provided a telephone number$/')]
    public function iCanSeeMyAddressAttorneyRoleDonorDetailsAndThatIHaveNotProvidedATelephoneNumber(): void
    {
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->town);
        $this->assertPageContainsTranslatedText('common.value-attorney');
        $this->ui->assertPageContainsText($this->lpa->donor->firstname . ' ' . $this->lpa->donor->surname);
        $this->ui->assertPageContainsText((new DateTime($this->lpa->donor->dob))->format('j F Y'));
        $this->assertPageContainsTranslatedText('request-activation-key.check-details.value-not-provided');
    }

    #[Given('/^I can see my address, attorney role, donor details and address on paper LPA marked unsure$/')]
    public function iCanSeeMyAddressAttorneyRoleDonorDetailsAndAddressOnPaperLpaAsUnsure(): void
    {
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->town);
        $this->assertPageContainsTranslatedText('common.value-attorney');
        $this->ui->assertPageContainsText($this->lpa->donor->firstname . ' ' . $this->lpa->donor->surname);
        $this->ui->assertPageContainsText((new DateTime($this->lpa->donor->dob))->format('j F Y'));
        $this->assertPageContainsTranslatedText('request-activation-key.check-details.value-not-sure');
    }

    #[Then('/^I can see the paper address I have input$/')]
    public function iCanSeeThePaperAddressIHaveInput(): void
    {
        $this->ui->assertPageContainsText('Unit 18 Peacock Avenue Boggy Bottom Hertfordshire DE65 AAA');
    }

    #[Given('/^I can see my address, donor role, attorney details and telephone number$/')]
    public function iCanSeeMyAddressDonorRoleAttorneyDetailsAndTelephoneNumber(): void
    {
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->town);
        $this->assertPageContainsTranslatedText('common.value-donor');
        $this->ui->assertPageContainsText(
            $this->lpa->attorneys[0]->firstname . ' ' . $this->lpa->attorneys[0]->surname
        );
        $this->ui->assertPageContainsText((new DateTime($this->lpa->attorneys[0]->dob))->format('j F Y'));
        $this->ui->assertPageContainsText('0123456789');
    }

    #[Then('/^I can only see my telephone number$/')]
    public function iCanOnlySeeMyTelephoneNumber(): void
    {
        $this->ui->assertPageContainsText('0123456789');
        $this->assertPageNotContainsTranslatedText('request-activation-key.check-details.label-role');
        $this->assertPageNotContainsTranslatedText('request-activation-key.check-details.label-donor-name');
        $this->assertPageNotContainsTranslatedText('request-activation-key.check-details.label-donor-dob');
    }

    #[Given('/^I can see my address, donor role, attorney details and that I have not provided a telephone number$/')]
    public function iCanSeeMyAddressDonorRoleAttorneyDetailsAndThatIHaveNotProvidedATelephoneNumber(): void
    {
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->assertPageContainsText($this->lpa->donor->addresses[0]->town);
        $this->ui->assertPageContainsText(
            $this->lpa->attorneys[0]->firstname . ' ' . $this->lpa->attorneys[0]->surname
        );
        $this->ui->assertPageContainsText((new DateTime($this->lpa->attorneys[0]->dob))->format('j F Y'));
        $this->assertPageContainsTranslatedText('common.value-donor');
        $this->assertPageContainsTranslatedText('request-activation-key.check-details.value-not-provided');
    }

    #[Given('/^I can see my role is now correctly set as the Attorney$/')]
    public function iCanSeeMyRoleIsNowCorrectlySetAsTheAttorney(): void
    {
        $this->assertPageContainsTranslatedText('common.value-attorney');
        $this->assertPageContainsTranslatedText('request-activation-key.check-details.label-donor-name');
        $this->ui->assertPageContainsText($this->lpa->donor->firstname . ' ' . $this->lpa->donor->surname);
        $this->ui->assertPageContainsText((new DateTime($this->lpa->donor->dob))->format('j F Y'));
        $this->assertPageContainsTranslatedText('request-activation-key.check-details.value-not-provided');
    }

    #[Given('/^I can see my role is now correctly set as the Donor$/')]
    public function iCanSeeMyRoleIsNowCorrectlySetAsTheDonor(): void
    {
        $this->assertPageContainsTranslatedText('common.value-donor');
        $this->ui->assertPageNotContainsText($this->lpa->donor->firstname . ' ' . 'Different');
        $this->ui->assertPageNotContainsText((new DateTime($this->lpa->donor->dob))->format('j F Y'));
        $this->ui->assertPageContainsText('0123456789');
    }

    #[Given('/^I can see the donors name is now correct$/')]
    public function iCanSeeTheDonorsNameIsNowCorrect(): void
    {
        $this->assertPageContainsTranslatedText('common.value-attorney');
        $this->ui->assertPageContainsText($this->lpa->donor->firstname . ' ' . 'Different');
        $this->ui->assertPageContainsText((new DateTime($this->lpa->donor->dob))->format('j F Y'));
        $this->ui->assertPageContainsText('0123456789');
    }

    #[When('/^I change the donors name$/')]
    public function iChangeTheDonorsName(): void
    {
        $this->ui->assertPageAddress('/lpa/add/donor-details');
        $this->ui->fillField('donor_last_name', 'Different');
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I confirm my role on the LPA as an (.*)$/')]
    public function iConfirmMyRoleOnTheLPAAsAn($role): void
    {
        $this->iAmAskedForMyRoleOnTheLPA();
        $this->iConfirmThatIAmThe($role);
    }

    #[Given('/^I confirm that I am the (.*)$/')]
    public function iConfirmThatIAmThe($role): void
    {
        $this->ui->fillField('actor_role_radio', $role);
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I confirm details shown to me of the found LPA are correct$/')]
    public function iConfirmDetailsShownToMeOfTheFoundLPAAreCorrect(): void
    {
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_NO_CONTENT,
                json_encode([]),
                self::ADD_OLDER_LPA_CONFIRM
            )
        );

        // API call for Notify
        $this->apiFixtures->append(ContextUtilities::newResponse(StatusCodeInterface::STATUS_OK, json_encode([])));

        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->pressButton('Yes, continue');
    }

    #[When('/^I confirm that those details are correct$/')]
    #[When('/^I confirm the details I provided are correct$/')]
    #[Then('/^I am taken back to the check answers page$/')]
    public function iConfirmTheDetailsIProvidedAreCorrect(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('Check your answers');
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I do not see my information$/')]
    public function iDoNotSeeMyInformation(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/your-name');

        $this->ui->assertFieldNotContains('first_names', 'The Attorney');
        $this->ui->assertFieldNotContains('last_name', 'Person');
    }

    #[When('/^I request another activation key$/')]
    public function iRequestAnotherActivationKey(): void
    {
        $this->ui->getSession()->getPage()->find('css', 'main a[href$="requestAnother=true"]')->click();
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
    }

    #[Given('/^I have successfully requested an activation key$/')]
    public function iHaveSuccessfullyRequestedAnActivationKey(): void
    {
        $this->iAmOnTheCheckLPADetailsPage();
        $this->iConfirmDetailsShownToMeOfTheFoundLPAAreCorrect();
        $this->aLetterIsRequestedContainingAOneTimeUseCode();
    }

    #[Given('/^I have requested another activation key for the same person$/')]
    public function iHaveRequestedAnotherActivationKeyForTheSamePerson(): void
    {
        $this->iRequestAnotherActivationKey();
        $this->iEnterTheReferenceNumberOfAnotherLpa();
        $this->iContinueFromTheYourNamePage();
        $this->iAmAskedToCheckMyAnswersForTheOtherLpa();
    }

    #[When('/^I start again from the beginning$/')]
    public function iStartAgainFromTheBeginning(): void
    {
        $this->ui->visit('/lpa/request-code/lpa-reference-number?startAgain=true');
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
    }

    #[When('/^I enter the reference number of another LPA$/')]
    public function iEnterTheReferenceNumberOfAnotherLpa(): void
    {
        $this->ui->fillField('opg_reference_number', '700000000138');
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I can see the reference number of the other LPA$/')]
    public function iCanSeeTheReferenceNumberOfTheOtherLpa(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
        $this->ui->assertFieldContains('opg_reference_number', '700000000138');
    }

    #[Then('/^I can see my name has already been filled in$/')]
    public function iCanSeeMyNameHasAlreadyBeenFilledIn(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/your-name');

        [
            $firstNames,
            $lastName,
        ] = $this->donorNames();
        $this->ui->assertFieldContains('first_names', $firstNames);
        $this->ui->assertFieldContains('last_name', $lastName);
    }

    #[Then('/^I can see my name has not been filled in$/')]
    public function iCanSeeMyNameHasNotBeenFilledIn(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/your-name');

        [
            $firstNames,
            $lastName,
        ] = $this->donorNames();
        $this->ui->assertFieldNotContains('first_names', $firstNames);
        $this->ui->assertFieldNotContains('last_name', $lastName);
    }

    #[When('/^I continue from the your name page$/')]
    public function iContinueFromTheYourNamePage(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/your-name');
        $this->ui->pressButton('Continue');
    }

    #[When('/^I change the name to a different person$/')]
    public function iChangeTheNameToADifferentPerson(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/your-name');
        $this->ui->fillField('first_names', 'Different');
        $this->ui->fillField('last_name', 'Person');
    }

    #[Then('/^I am asked for my date of birth without it being filled in$/')]
    public function iAmAskedForMyDateOfBirthWithoutItBeingFilledIn(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/date-of-birth');
        $this->ui->assertFieldContains('dob[day]', '');
        $this->ui->assertFieldContains('dob[month]', '');
        $this->ui->assertFieldContains('dob[year]', '');
    }

    #[When('/^I provide the date of birth of the different person$/')]
    public function iProvideTheDateOfBirthOfTheDifferentPerson(): void
    {
        $this->ui->fillField('dob[day]', '09');
        $this->ui->fillField('dob[month]', '02');
        $this->ui->fillField('dob[year]', '1998');
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I am asked where I currently live without it being filled in$/')]
    public function iAmAskedWhereICurrentlyLiveWithoutItBeingFilledIn(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/postcode');
        $this->ui->assertFieldContains('postcode', '');
    }

    #[When('/^I provide the postcode of the different person$/')]
    public function iProvideThePostcodeOfTheDifferentPerson(): void
    {
        $this->ui->fillField('live_in_uk', 'Yes');
        $this->ui->fillField('postcode', 'ABC123');
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I am asked to check my answers for the different person$/')]
    public function iAmAskedToCheckMyAnswersForTheDifferentPerson(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('700000000138');
        $this->ui->assertPageContainsText('Different Person');
        $this->ui->assertPageContainsText('9 February 1998');
        $this->ui->assertPageContainsText('ABC123');
    }

    #[Then('/^I am asked to check my answers for the other LPA$/')]
    public function iAmAskedToCheckMyAnswersForTheOtherLpa(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('Check your answers');
        $this->ui->assertPageContainsText('700000000138');

        [
            $firstNames,
            $lastName,
        ] = $this->donorNames();
        $this->ui->assertPageContainsText($firstNames . ' ' . $lastName);
    }

    /**
     * @return array{string, string}
     */
    private function donorNames(): array
    {
        if (isset($this->lpa->uId)) {
            return [
                $this->lpa->donor->firstname . ' ' . $this->lpa->donor->middlenames,
                $this->lpa->donor->surname,
            ];
        }

        return [
            $this->lpa->donor->firstNames,
            $this->lpa->donor->lastName,
        ];
    }

    #[Given('/^I have provided my current address$/')]
    public function iHaveProvidedMyCurrentAddress(): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-address');
        $this->ui->fillField('actor_address_1', $this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->fillField('actor_address_town', $this->lpa->donor->addresses[0]->town);
        $this->ui->fillField('actor_address_check_radio', 'Yes');
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I select (.*) the address is same as on paper LPA$/')]
    public function iSelectIAmNotSureTheAddressIsSameAsOnPaperLPA($selection): void
    {
        if ($selection === 'I am not sure') {
            $this->ui->assertPageAddress('/lpa/add/actor-address');
            $this->ui->fillField('actor_address_1', $this->lpa->donor->addresses[0]->addressLine1);
            $this->ui->fillField('actor_address_town', $this->lpa->donor->addresses[0]->town);
            $this->ui->fillField('actor_address_check_radio', 'Not sure');
            $this->ui->pressButton('Continue');
        }
    }

    #[Given('/^I fill in my (.*) address and I select the address is (.*) as on paper LPA$/')]
    public function iSelectTheAddressIsNotSameAsOnPaperLPA($ukOrAbroad, $selection): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-address');

        if ($ukOrAbroad === 'UK') {
            $this->ui->fillField('actor_address_1', $this->lpa->donor->addresses[0]->addressLine1);
            $this->ui->fillField('actor_address_town', $this->lpa->donor->addresses[0]->town);
        } elseif ($ukOrAbroad === 'abroad') {
            $this->ui->fillField('actor_abroad_address', $this->lpa->donor->addresses[0]->addressLine1);
        }


        $radioValue = $selection === 'not the same' ? 'No' : 'Yes';
        $this->ui->fillField('actor_address_check_radio', $radioValue);
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I select this is not the address same as on paper LPA$/')]
    #[When('/^I click the Continue button$/')]
    public function iHaveNotGivenTheAddressOnThePaperLPA(): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-address');
        $this->ui->fillField('actor_address_1', $this->lpa->donor->addresses[0]->addressLine1);
        $this->ui->fillField('actor_address_town', $this->lpa->donor->addresses[0]->town);
        $this->ui->fillField('actor_address_check_radio', 'No');
        $this->ui->pressButton('Continue');
    }

    #[Given('/^I provide details of the donor to verify that I am an attorney$/')]
    public function iProvideDetailsOfTheDonorToVerifyThatIAmAnAttorney(): void
    {
        $this->iAmAskedToProvideTheDonorSDetailsToVerifyThatIAmTheAttorney();
        $this->iProvideTheDonorSDetails();
    }

    #[Then('/^I am asked for my full address$/')]
    #[Then('/^I will be navigated back to more details page$/')]
    public function iWillBeAskedForMyFullAddress(): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-address');

        if ($this->live_in_uk === 'Yes') {
            $this->ui->assertElementOnPage('input#actor_address_1');
        } else {
            $this->ui->assertElementOnPage('textarea#actor_abroad_address');
        }
    }

    #[Given('/^I have given the address on the paper LPA$/')]
    public function iHaveGivenTheAddressOnThePaperLPA(): void
    {
        $this->iAmAskedForMyAddressFromThePaperLPA();
        $this->iInputAValidPaperLPAAddress();
        $this->ui->pressButton('Continue');
    }

    #[Then('/^My current address is recorded in the Sirius task$/')]
    public function myCurrentAddressIsRecordedInTheSiriusTask(): void
    {
        $requests = array_values(
            array_filter(
                $this->base->mockClientHistoryContainer,
                fn (array $request): bool => $request['request']->getUri()->getPath() === '/v1/older-lpa/cleanse',
            )
        );

        Assert::assertStringContainsString(
            sprintf(
                'Current postal address: %s, %s, %s\n',
                $this->lpa->donor->addresses[0]->addressLine1,
                $this->lpa->donor->addresses[0]->town,
                strtoupper((string) $this->lpa->donor->addresses[0]->postcode)
            ),
            $requests[0]['request']->getBody()->getContents()
        );
    }

    #[Given('/^starts the Add an Older LPA journey$/')]
    public function startsTheAddAnOlderLPAJourney(): void
    {
        $this->iHaveBeenGivenAccessToUseAnLPAViaCredentials();

        $this->ui->visit('/lpa/request-code/lpa-reference-number');
        $this->ui->fillField('opg_reference_number', $this->lpa->uId);
        $this->ui->pressButton('Continue');
    }

    #[Given('/^The activation key not been received or was lost$/')]
    #[Then('/^I will receive an email confirming this information$/')]
    #[Given('/^My LPA was registered \'on or after\' 1st September 2019$/')]
    public function theActivationKeyHasBeenReceivedOrWasLost(): void
    {
        //Not needed for this context
    }

    #[When('/^I enter both a telephone number and select that I cannot take calls$/')]
    public function iEnterBothATelephoneNumberAndSelectThatICannotTakeCalls(): void
    {
        $this->ui->fillField('telephone_option[telephone]', '0123456789');
        $this->ui->fillField('telephone_option[no_phone]', 'yes');
        $this->ui->pressButton('Continue');
    }

    #[When('/^I enter nothing$/')]
    public function iEnterNothing(): void
    {
        $this->ui->pressButton('Continue');
    }

    #[Given('I have been given access to use an LPA via a paper document')]
    public function iHaveBeenGivenAccessToUseAnLPAViaCredentials(): void
    {
        $this->lpa = json_decode(file_get_contents(__DIR__ . '../../../../test/fixtures/full_example.json'));

        $this->activationCode = null;

        $this->userLpaActorToken = '987654321';
        $this->actorId           = 9;
        $this->actorUId          = '700000000054';

        $this->lpaData = [
            'user-lpa-actor-token'       => $this->userLpaActorToken,
            'date'                       => 'today',
            'actor'                      => [
                'type'    => 'primary-attorney',
                'details' => [
                    'addresses'    => [
                        [
                            'addressLine1' => '',
                            'addressLine2' => '',
                            'addressLine3' => '',
                            'country'      => '',
                            'county'       => '',
                            'id'           => 0,
                            'postcode'     => '',
                            'town'         => '',
                            'type'         => 'Primary',
                        ],
                    ],
                    'companyName'  => null,
                    'dob'          => '1975-10-05',
                    'email'        => 'string',
                    'firstname'    => 'Ian',
                    'id'           => 0,
                    'middlenames'  => null,
                    'salutation'   => 'Mr',
                    'surname'      => 'Deputy',
                    'systemStatus' => true,
                    'uId'          => '700000000054',
                ],
            ],
            'applicationHasRestrictions' => true,
            'applicationHasGuidance'     => false,
            'lpa'                        => $this->lpa,
        ];
    }

    #[Given('I have a modernised LPA')]
    public function iHaveAModernisedLpa(): void
    {
        $this->lpa = json_decode(file_get_contents(__DIR__ . '../../../../test/fixtures/4UX3.json'));

        $this->activationCode = null;

        // reset as unused
        $this->userLpaActorToken = '';
        $this->actorId           = 0;
        $this->actorUId          = '';

        $this->lpaData = [
            'user-lpa-actor-token'       => $this->userLpaActorToken,
            'date'                       => 'today',
            'actor'                      => [
                'type'    => 'primary-attorney',
                'details' => [
                    'addresses'    => [
                        [
                            'addressLine1' => '',
                            'addressLine2' => '',
                            'addressLine3' => '',
                            'country'      => '',
                            'county'       => '',
                            'id'           => 0,
                            'postcode'     => '',
                            'town'         => '',
                            'type'         => 'Primary',
                        ],
                    ],
                    'companyName'  => null,
                    'dob'          => '1982-07-24',
                    'email'        => 'string',
                    'firstname'    => 'Herman',
                    'id'           => 0,
                    'middlenames'  => null,
                    'salutation'   => null,
                    'surname'      => 'Seakrest',
                    'systemStatus' => true,
                    'uId'          => '9ac5cb7c-fc75-40c7-8e53-059f36dbbe3d',
                ],
            ],
            'applicationHasRestrictions' => true,
            'applicationHasGuidance'     => false,
            'lpa'                        => $this->lpa,
        ];
    }

    #[Given('/^I have reached the check details and consent page as the Attorney$/')]
    public function iHaveReachedTheCheckDetailsAndConsentPageAsTheAttorney(): void
    {
        $this->myLPAHasBeenFoundButMyDetailsDidNotMatch();
        $this->iHaveProvidedMyCurrentAddress();
        $this->iConfirmThatIAmThe('Attorney');
        $this->iProvideTheDonorsDetails();
        $this->whenIEnterMyTelephoneNumber();
        $this->iAmAskedToConsentAndConfirmMyDetails();
        $this->iCanSeeMyAddressAttorneyRoleDonorDetailsAndTelephoneNumber();
    }

    #[Given('/^I have reached the check details and consent page as the Donor$/')]
    public function iHaveReachedTheCheckDetailsAndConsentPageAsTheDonor(): void
    {
        $this->myLPAHasBeenFoundButMyDetailsDidNotMatch();
        $this->iHaveProvidedMyCurrentAddress();
        $this->iConfirmThatIAmThe('Donor');
        $this->iProvideTheAttorneyDetails();
        $this->iSelectThatICannotTakeCalls();
        $this->iAmAskedToConsentAndConfirmMyDetails();
        $this->iCanSeeMyAddressDonorRoleAttorneyDetailsAndThatIHaveNotProvidedATelephoneNumber();
    }

    #[Given('/^I have reached the check details and consent page and said I am unsure of my address on paper LPA$/')]
    public function iHaveReachedTheCheckDetailsAndConsentPageAsTheAttorneyAndSaidUnsureOfAddressOnPaperLpa(): void
    {
        $this->myLPAHasBeenFoundButMyDetailsDidNotMatch();
        $this->iSelectIAmNotSureTheAddressIsSameAsOnPaperLPA('I am not sure');
        $this->iConfirmThatIAmThe('Attorney');
        $this->iProvideTheDonorsDetails();
        $this->iSelectThatICannotTakeCalls();
        $this->iAmAskedToConsentAndConfirmMyDetails();
        $this->iCanSeeMyAddressAttorneyRoleDonorDetailsAndAddressOnPaperLpaAsUnsure();
    }

    #[Given('I have requested an activation key with valid details')]
    #[Given('I reach the Check answers part of the Add an Older LPA journey')]
    public function iHaveRequestedAnActivationKeyWithValidDetails(): void
    {
        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iRequestAnActivationKeyWithValidDetails();
        $this->iAmAskedToCheckMyAnswersBeforeRequestingAnActivationKey();
    }

    #[Given('I have requested an activation key')]
    public function iHaveRequestedAnActivationKey(): void
    {
        /* not needed */
    }

    #[Given('I have requested an activation key with valid details and do not live in the UK')]
    public function iHaveRequestedAnActivationKeyWithValidDetailsAndDoNotLiveInUK(): void
    {
        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iRequestAnActivationKeyWithValidDetailsAndDoNotLiveInTheUK();
        $this->iAmAskedToCheckMyAnswers();
    }

    #[Then('/^I press continue and I am taken back to the check answers page$/')]
    public function iPressContinueAndIAmTakenBackToTheCheckAnswersPage(): void
    {
        $this->ui->pressButton('Continue');
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
    }

    #[When('I provide details from an LPA registered before Sept 2019')]
    public function iProvideDetailsFromAnLpaRegisteredBeforeSept2019(): void
    {
        $this->fillAndSubmitOlderLpaForm();

        // Setup fixture for success response
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'LPA not eligible due to registration date',
                        'details' => 'LPA not eligible due to registration date',
                        'data'    => [],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );
    }

    #[When('I provide details that do not match a valid paper document')]
    public function iProvideDetailsThatDoNotMatchAValidPaperDocument(): void
    {
        $this->fillAndSubmitOlderLpaForm();

        // Setup fixture for success response
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'LPA details do not match',
                        'details' => 'LPA details do not match',
                        'data'    => [],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );
    }

    #[When('I provide an LPA number that does not exist')]
    public function iProvideAnLPANumberThatDoesNotExist(): void
    {
        $this->fillAndSubmitOlderLpaForm();

        // Setup fixture for success response
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_NOT_FOUND,
                json_encode(
                    [
                        'title'   => 'LPA not found',
                        'details' => 'LPA not found',
                        'data'    => [],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );
    }

    #[When('/^I provide invalid (.*) details of (.*) (.*) (.*)$/')]
    public function iProvideInvalidDonorDetailsOf($actor, $firstnames, $surname, $dob): void
    {
        if ($actor === 'donor') {
            $this->ui->assertPageAddress('/lpa/add/donor-details');
            $this->ui->fillField('donor_first_names', $firstnames);
            $this->ui->fillField('donor_last_name', $surname);

            if (!empty($dob)) {
                $dobParts = explode('-', (string) $dob);
                $this->ui->fillField('donor_dob[day]', $dobParts[0]);
                $this->ui->fillField('donor_dob[month]', $dobParts[1]);
                $this->ui->fillField('donor_dob[year]', $dobParts[2]);
            }
        }
        if ($actor === 'attorney') {
            $this->ui->assertPageAddress('/lpa/add/attorney-details');
            $this->ui->fillField('attorney_first_names', $firstnames);
            $this->ui->fillField('attorney_last_name', $surname);

            if (!empty($dob)) {
                $dobParts = explode('-', (string) $dob);
                $this->ui->fillField('attorney_dob[day]', $dobParts[0]);
                $this->ui->fillField('attorney_dob[month]', $dobParts[1]);
                $this->ui->fillField('attorney_dob[year]', $dobParts[2]);
            }
        }

        $this->ui->pressButton('Continue');
    }

    #[When('I provide the details from a valid paper document')]
    public function iProvideTheDetailsFromAValidPaperDocument(): void
    {
        $createdDate = (new DateTime())->modify('-14 days');
        $this->fillAndSubmitOlderLpaForm();

        /**
         * This step definition needs to behave differently dependent on some prior context step
         */
        if ($this->activationCode === null) {
            // Setup fixture for success response
            $this->apiFixtures->append(
                ContextUtilities::newResponse(
                    StatusCodeInterface::STATUS_OK,
                    json_encode(
                        isset($this->lpa->uId) ? [
                            'donor'       => [
                                'uId'        => $this->lpa->donor->uId,
                                'firstnames' => sprintf(
                                    '%s %s',
                                    $this->lpa->donor->firstname,
                                    $this->lpa->donor->middlenames,
                                ),
                                'surname'    => $this->lpa->donor->surname,
                            ],
                            'lpa-id'      => $this->lpa->uId,
                            'caseSubtype' => $this->lpa->caseSubtype,
                            'role'        => 'donor',
                        ] : [
                            'donor'       => [
                                'uId'        => $this->lpa->donor->uid,
                                'firstnames' => $this->lpa->donor->firstNames,
                                'surname'    => $this->lpa->donor->lastName,
                            ],
                            'lpa-id'      => $this->lpa->uid,
                            'caseSubtype' => $this->lpa->lpaType,
                            'role'        => 'donor',
                        ]
                    ),
                    self::ADD_OLDER_LPA_VALIDATE
                )
            );
        } else {
            // Setup fixture for activation key already existing
            $this->apiFixtures->append(
                ContextUtilities::newResponse(
                    StatusCodeInterface::STATUS_BAD_REQUEST,
                    json_encode(
                        [
                            'title'   => 'Bad request',
                            'details' => 'LPA has an activation key already',
                            'data'    => [
                                'donor'                => [
                                    'uId'        => $this->lpa->donor->uId,
                                    'firstnames' => sprintf(
                                        '%s %s',
                                        $this->lpa->donor->firstname,
                                        $this->lpa->donor->middlenames,
                                    ),
                                    'surname'    => $this->lpa->donor->surname,
                                ],
                                'caseSubtype'          => $this->lpa->caseSubtype,
                                'lpaActorToken'        => $this->userLpaActorToken,
                                'activationKeyDueDate' => $createdDate->format('c'),
                            ],
                        ]
                    ),
                    self::ADD_OLDER_LPA_VALIDATE
                )
            );
        }
    }

    #[When('/^I provide the details from a valid paper LPA which I have already added to my account$/')]
    public function iProvideTheDetailsFromAValidPaperLPAWhichIHaveAlreadyAddedToMyAccount(): void
    {
        $this->fillAndSubmitOlderLpaForm();

        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Bad request',
                        'details' => 'LPA already added',
                        'data'    => [
                            'donor'         => [
                                'uId'        => $this->lpa->donor->uId,
                                'firstnames' => sprintf(
                                    '%s %s',
                                    $this->lpa->donor->firstname,
                                    $this->lpa->donor->middlenames,
                                ),
                                'surname'    => $this->lpa->donor->surname,
                            ],
                            'caseSubtype'   => $this->lpa->caseSubtype,
                            'lpaActorToken' => $this->userLpaActorToken,
                        ],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );
    }

    #[When('/^I provide the donor\'s details$/')]
    public function iProvideTheDonorsDetails(): void
    {
        $this->ui->assertPageAddress('/lpa/add/donor-details');
        $this->ui->fillField('donor_first_names', $this->lpa->donor->firstname);
        $this->ui->fillField('donor_last_name', $this->lpa->donor->surname);

        $donorDob = new DateTime($this->lpa->donor->dob);
        $this->ui->fillField('donor_dob[day]', $donorDob->format('d'));
        $this->ui->fillField('donor_dob[month]', $donorDob->format('m'));
        $this->ui->fillField('donor_dob[year]', $donorDob->format('Y'));
        $this->ui->pressButton('Continue');
    }

    #[When('/^I request an activation key with an invalid DOB format of "([^"]*)" "([^"]*)" "([^"]*)"$/')]
    public function iRequestAnActivationKeyWithAnInvalidDOBFormatOf($day, $month, $year): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/date-of-birth');
        $this->ui->fillField('dob[day]', $day);
        $this->ui->fillField('dob[month]', $month);
        $this->ui->fillField('dob[year]', $year);
        $this->ui->pressButton('Continue');
    }

    #[When('/^I request an activation key with an invalid live in the UK answer (.*) (.*)$/')]
    public function iRequestAnActivationKeyWithAnInvalidLiveInTheUKAnswer($liveInUK, $postcode): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/postcode');
        if ($liveInUK !== '') {
            $this->ui->fillField('live_in_uk', $liveInUK);
        }
        $this->ui->fillField('postcode', $postcode);
        $this->ui->pressButton('Continue');
    }

    #[When('/^I request an activation key with an invalid lpa reference number format of "([^"]*)"$/')]
    public function iRequestAnActivationKeyWithAnInvalidLpaReferenceNumberFormatOf($referenceNumber): void
    {
        $this->ui->fillField('opg_reference_number', $referenceNumber);
        $this->ui->pressButton('Continue');
    }

    #[When('/^I request an activation key with valid details$/')]
    public function iRequestAnActivationKeyWithValidDetails(): void
    {
        $formData = [
            'opg_reference_number' => '700018506654',
            'first_names'          => 'The Attorney',
            'last_name'            => 'Person',
            'live_in_uk'           => 'Yes',
            'postcode'             => 'ABC123',
            'dob[day]'             => '09',
            'dob[month]'           => '02',
            'dob[year]'            => '1998',
        ];

        $this->fillForm($formData);
    }

    #[When('/^I request an activation key with valid details and I do not live in the UK$/')]
    public function iRequestAnActivationKeyWithValidDetailsAndDoNotLiveInTheUK(): void
    {
        $formData = [
            'opg_reference_number' => '700000000054',
            'first_names'          => 'Ian',
            'last_name'            => 'Deputy',
            'live_in_uk'           => 'No',
            'dob[day]'             => '05',
            'dob[month]'           => '10',
            'dob[year]'            => '1975',
        ];

        $this->fillForm($formData);
    }

    #[Then('/^I request for a new activation key again$/')]
    public function iRequestForANewActivationKeyAgain(): void
    {
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_NO_CONTENT,
                json_encode([]),
                self::ADD_OLDER_LPA_CONFIRM
            )
        );

        // API call for Notify
        $this->apiFixtures->append(ContextUtilities::newResponse(StatusCodeInterface::STATUS_OK, json_encode([])));

        $this->ui->pressButton('Continue and ask for a new key');
    }

    #[Given('/^I request to change my role$/')]
    public function iRequestToChangeMyRole(): void
    {
        $this->ui->clickLink('change-your-role');
    }

    #[Given('/^I request to change the donors name$/')]
    public function iRequestToChangeTheDonorsName(): void
    {
        $this->ui->clickLink('change-donors-name');
    }

    #[Given('/^I request to change the address response$/')]
    public function iRequestToChangeTheAddressResponse(): void
    {
        $this->ui->clickLink('change-address-on-paper');
    }

    #[When('/^I request to go back and change my date of birth/')]
    public function iRequestToGoBackAndChangeMyDateOfBirth(): void
    {
        $this->ui->clickLink('change-date-of-birth');
    }

    #[When('/^I request to go back and change my LPA reference number/')]
    public function iRequestToGoBackAndChangeMyLpaReferenceNumber(): void
    {
        $this->ui->clickLink('change-reference-number');
    }

    #[When('/^I request to go back and change my names/')]
    public function iRequestToGoBackAndChangeMyNames(): void
    {
        $this->ui->clickLink('change-name');
    }

    #[When('/^I request to go back and change my postcode/')]
    public function iRequestToGoBackAndChangeMyPostcode(): void
    {
        $this->ui->clickLink('change-postcode');
    }

    #[When('/^I request to go back$/')]
    public function iRequestToGoBack(): void
    {
        $this->ui->clickLink('Back');
    }

    #[When('/^I press cancel/')]
    public function iPressCancel(): void
    {
        $this->ui->clickLink('Cancel');
    }

    #[When('/^I select that I cannot take calls$/')]
    public function iSelectThatICannotTakeCalls(): void
    {
        $this->ui->assertPageAddress('/lpa/add/contact-details');
        $this->ui->fillField('telephone_option[no_phone]', 'yes');
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I should have an option to regenerate an activation key for the old LPA I want to add$/')]
    public function iShouldHaveAnOptionToRegenerateAnActivationKeyForTheOldLPAIWantToAdd(): void
    {
        $this->iProvideTheDetailsFromAValidPaperDocument();
        $this->iConfirmTheDetailsIProvidedAreCorrect();
        $this->iAmToldThatIHaveAnActivationKeyForThisLpaAndWhereToFindIt();

        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('Continue and ask for a new key');
    }

    #[When('/^I visit the Date of Birth page without filling out the form$/')]
    public function iVisitTheDateOfBirthPageWithoutFillingOutTheForm(): void
    {
        $this->ui->visit('/lpa/request-code/date-of-birth');
    }

    #[When('/^I visit the Postcode page without filling out the form$/')]
    public function iVisitThePostcodePageWithoutFillingOutTheForm(): void
    {
        $this->ui->visit('/lpa/request-code/postcode');
    }

    #[When('/^I visit the Your Name page without filling out the form$/')]
    public function iVisitTheYourNamePageWithoutFillingOutTheForm(): void
    {
        $this->ui->visit('/lpa/request-code/your-name');
    }

    #[Then('/^The address given on the paper LPA is recorded in the Sirius task$/')]
    public function theAddressGivenOnThePaperLPAIsRecordedInTheSiriusTask(): void
    {
        $requests = array_values(
            array_filter(
                $this->base->mockClientHistoryContainer,
                fn (array $request): bool => $request['request']->getUri()->getPath() === '/v1/older-lpa/cleanse',
            )
        );

        Assert::assertStringContainsString(
            'Address on LPA: Unit 18, Peacock Avenue, Boggy Bottom, Hertfordshire, DE65 AAA',
            $requests[0]['request']->getBody()->getContents()
        );
    }

    #[Then('/^It is recorded in the sirius task that the user lives abroad$/')]
    public function itIsRecordedInTheSiriusTaskThatTheUserLivesAbroad(): void
    {
        $requests = array_values(
            array_filter(
                $this->base->mockClientHistoryContainer,
                fn (array $request): bool => $request['request']->getUri()->getPath() === '/v1/older-lpa/cleanse',
            )
        );

        Assert::assertStringContainsString(
            'Requester is not a UK resident',
            $requests[0]['request']->getBody()->getContents()
        );
    }

    #[When('/^I enter my telephone number$/')]
    #[Given('I provide my telephone number')]
    public function whenIEnterMyTelephoneNumber(): void
    {
        $this->ui->assertPageAddress('/lpa/add/contact-details');
        $this->ui->fillField('telephone_option[telephone]', '0123456789');
        $this->ui->pressButton('Continue');
    }

    #[Given('/^My LPA has been found but my details did not match$/')]
    public function myLPAHasBeenFoundButMyDetailsDidNotMatch(): void
    {
        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iProvideDetailsThatDoNotMatchAValidPaperDocument();
        $this->iConfirmTheDetailsIProvidedAreCorrect();
    }

    #[Given('/^I am asked for my address from the paper LPA$/')]
    #[Then('/^I will be navigated back to address on paper page$/')]
    public function iAmAskedForMyAddressFromThePaperLPA(): void
    {
        $this->ui->visit('/lpa/add/address-on-paper');
    }

    #[Then('/^I am shown an error telling me to input the paper address$/')]
    public function iAmShownAnErrorTellingMeToInputThePaperAddress(): void
    {
        $this->ui->assertPageContainsText('Enter your address on the paper LPA');
    }

    #[Then('/^I am shown an error telling me to (.*) on the LPA$/')]
    public function iAmShownAnErrorTellingMeToMakeEntriesOnTheLPA($selection): void
    {
        if ($selection === 'select my role') {
            $this->ui->assertPageContainsText('Select whether you are the donor or an attorney on the LPA');
        } elseif ($selection === 'select if current address') {
            $this->ui->assertPageContainsText(
                'Select whether this is the same address as your address on the paper LPA'
            );
        }
    }

    #[When('/^I input a valid paper LPA address$/')]
    public function iInputAValidPaperLPAAddress(): void
    {
        $this->ui->fillField(
            'address_on_paper_area',
            "Unit 18 \n Peacock Avenue \n Boggy Bottom \n Hertfordshire \n DE65 AAA"
        );
        $this->ui->pressButton('Continue');
    }

    protected function fillAndSubmitOlderLpaForm()
    {
        if (isset($this->lpa->uId)) {
            $this->ui->fillField('opg_reference_number', $this->lpa->uId);
            $this->ui->pressButton('Continue');

            $this->ui->fillField(
                'first_names',
                $this->lpa->donor->firstname . ' ' . $this->lpa->donor->middlenames
            );
            $this->ui->fillField('last_name', $this->lpa->donor->surname);
            $this->ui->pressButton('Continue');

            $date = new DateTime($this->lpa->donor->dob);
            $this->ui->fillField('dob[day]', $date->format('d'));
            $this->ui->fillField('dob[month]', $date->format('m'));
            $this->ui->fillField('dob[year]', $date->format('Y'));
            $this->ui->pressButton('Continue');

            $this->live_in_uk = 'Yes';
            $this->ui->fillField('live_in_uk', 'Yes');
            $this->ui->fillField('postcode', $this->lpa->donor->addresses[0]->postcode);
            $this->ui->pressButton('Continue');
        } else {
            $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
            $this->ui->fillField('opg_reference_number', $this->lpa->uid);
            $this->ui->pressButton('Continue');

            $this->ui->assertPageAddress('/lpa/request-code/your-name');
            $this->ui->fillField('first_names', $this->lpa->donor->firstNames);
            $this->ui->fillField('last_name', $this->lpa->donor->lastName);
            $this->ui->pressButton('Continue');

            $this->ui->assertPageAddress('/lpa/request-code/date-of-birth');
            $date = new DateTime($this->lpa->donor->dateOfBirth);
            $this->ui->fillField('dob[day]', $date->format('d'));
            $this->ui->fillField('dob[month]', $date->format('m'));
            $this->ui->fillField('dob[year]', $date->format('Y'));
            $this->ui->pressButton('Continue');

            $this->ui->assertPageAddress('/lpa/request-code/postcode');
            $this->live_in_uk = 'Yes';
            $this->ui->fillField('live_in_uk', 'Yes');
            $this->ui->fillField('postcode', $this->lpa->donor->address->postcode ?? 'x'); // TODO: this is broken
            $this->ui->pressButton('Continue');
        }
    }

    private function fillForm(array $array): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/lpa-reference-number');
        $this->ui->fillField('opg_reference_number', $array['opg_reference_number']);
        $this->ui->pressButton('Continue');

        $this->ui->fillField('first_names', $array['first_names']);
        $this->ui->fillField('last_name', $array['last_name']);
        $this->ui->pressButton('Continue');


        $this->ui->fillField('dob[day]', $array['dob[day]']);
        $this->ui->fillField('dob[month]', $array['dob[month]']);
        $this->ui->fillField('dob[year]', $array['dob[year]']);
        $this->ui->pressButton('Continue');

        $this->live_in_uk = $array['live_in_uk'];
        $this->ui->fillField('live_in_uk', $array['live_in_uk']);
        if (!empty($array['postcode'])) {
            $this->ui->fillField('postcode', $array['postcode']);
        }
        $this->ui->pressButton('Continue');
    }

    #[Then('/^I am on the Check we\'ve found the right LPA page$/')]
    #[Given('/^I have provided valid details that match the Lpa$/')]
    public function iAmOnTheCheckLPADetailsPage(): void
    {
        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iProvideTheDetailsFromAValidPaperDocument();
        $this->iConfirmTheDetailsIProvidedAreCorrect();
        $this->iAmShownTheDetailsOfAnLPA();
    }

    #[Then('/^I am shown the details of an LPA$/')]
    #[Then('/^I being the donor on the LPA I am not shown the donor name back again$/')]
    public function iAmShownTheDetailsOfAnLPA(): void
    {
        $this->ui->assertPageAddress('/lpa/request-code/check-answers');
        $this->ui->assertPageContainsText('Is this the LPA you need an activation key for?');
        $this->ui->assertPageNotContainsText(
            $this->translatedText('request-activation-key.confirm-lpa.label-donor-name')
        );
    }

    #[When('/^I realise this is not the correct LPA$/')]
    public function iRealiseThisIsNotTheCorrectLPA(): void
    {
        $this->ui->assertPageContainsText('No, try again');
        $this->ui->clickLink('No, try again');
    }

    #[Then('/^I am taken back to the start of the (.*) process$/')]
    public function iAmTakenBackToTheStartOfRequestAnActivationKeyProcess(): void
    {
        $this->ui->assertPageAddress('/lpa/add-by-paper-information');
    }

    #[When('/^I provide the details from a valid paper LPA which I have already requested an activation key for$/')]
    public function iProvideTheDetailsFromAValidPaperLPAWhichIHaveAlreadyRequestedAnActivationKeyFor(): void
    {
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Bad request',
                        'details' => 'Activation key already requested for LPA',
                        'data'    => [
                            'donor'                => [
                                'uId'        => $this->lpa->donor->uId,
                                'firstnames' => sprintf(
                                    '%s %s',
                                    $this->lpa->donor->firstname,
                                    $this->lpa->donor->middlenames,
                                ),
                                'surname'    => $this->lpa->donor->surname,
                            ],
                            'caseSubtype'          => $this->lpa->caseSubtype,
                            'activationKeyDueDate' => '2022-01-30',
                            'addedDate'            => '2022-01-16',
                        ],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );

        $this->fillAndSubmitOlderLpaForm();
    }

    #[When('I provide details of an LPA that is not registered')]
    public function iProvideDetailsDetailsOfAnLpaThatIsNotRegistered(): void
    {
        $this->fillAndSubmitOlderLpaForm();
        $this->lpa->status = 'Pending';

        // Setup fixture for mocking response of an unregistered LPA
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_BAD_REQUEST,
                json_encode(
                    [
                        'title'   => 'Bad Request',
                        'details' => 'LPA status invalid',
                        'data'    => [],
                    ]
                ),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );
    }

    #[When('I provide details of LPA registered after 1st September 2019 where do not match a valid paper document')]
    public function iProvideDetailOfAnLpaRegisteredAfterSep2019WhereDoNotMatchAValidPaperDocument(): void
    {
        $this->fillAndSubmitOlderLpaForm();

        // Setup fixture for status not found
        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_NOT_FOUND,
                json_encode([]),
                self::ADD_OLDER_LPA_VALIDATE
            )
        );
    }

    #[Given('/^I have provided details to add an LPA$/')]
    public function iHaveProvidedDetailsToAddAnLpa(): void
    {
        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iProvideTheDetailsFromAValidPaperDocument();
    }

    #[Given('/^My LPA was registered \\\'([^\\\']*)\\\' 1st September 2019 and LPA is \\\'([^\\\']*)\\\' as clean$/')]
    public function myLPAWasRegistered1stSeptemberAndLPAIsAsClean($regDate, $cleanseStatus): void
    {
        $this->lpa->lpaIsCleansed = $cleanseStatus !== 'not marked';

        $this->lpa->registrationDate = $regDate === 'before' ? '2019-08-31' : '2019-09-01';
    }

    #[Given('/^I have previously requested an activation key$/')]
    public function iHaveConfirmedTheDetailsOfAnOlderLpaAfterRequestingActivationKeyPreviously(): void
    {
        $this->iAmOnTheRequestAnActivationKeyPage();
        $this->iProvideTheDetailsFromAValidPaperLPAWhichIHaveAlreadyRequestedAnActivationKeyFor();
        $this->iConfirmTheDetailsIProvidedAreCorrect();
        $this->iAmToldThatIHaveAlreadyRequestedAnActivationKeyForThisLPA();
    }

    #[When('/^I request a new activation key$/')]
    public function iRequestANewActivationKey(): void
    {
        $earliestRegDate = '2019-09-01';

        if (!$this->lpa->lpaIsCleansed && $this->lpa->registrationDate < $earliestRegDate) {
            $this->apiFixtures->append(
                ContextUtilities::newResponse(
                    StatusCodeInterface::STATUS_BAD_REQUEST,
                    json_encode(
                        [
                            'title'   => 'Bad request',
                            'details' => 'LPA needs cleansing',
                            'data'    => [
                                'actor_id' => $this->actorUId,
                            ],
                        ]
                    ),
                    self::ADD_OLDER_LPA_CONFIRM
                )
            );

            $this->ui->assertPageAddress('/lpa/request-code/check-answers');
            $this->ui->pressButton('Continue');
        } else {
            $this->apiFixtures->append(
                ContextUtilities::newResponse(
                    StatusCodeInterface::STATUS_OK,
                    json_encode(
                        [
                            'data' => [
                                'donor'       => [
                                    'uId'        => $this->lpa->donor->uId,
                                    'firstnames' => sprintf(
                                        '%s %s',
                                        $this->lpa->donor->firstname,
                                        $this->lpa->donor->middlenames,
                                    ),
                                    'surname'    => $this->lpa->donor->surname,
                                ],
                                'caseSubtype' => $this->lpa->caseSubtype,
                                'lpa-id'      => $this->lpa->uId,
                                'role'        => 'donor',
                            ],
                        ]
                    ),
                    self::ADD_OLDER_LPA_CONFIRM
                )
            );

            $this->ui->assertPageAddress('/lpa/request-code/check-answers');
            $this->ui->pressButton('Continue');
        }
    }

    #[Then('/^I confirm details of the found LPA are correct$/')]
    public function iConfirmDetailsOfTheFoundLpaAreCorrect(): void
    {
        $earliestRegDate = '2019-09-01';

        if (!$this->lpa->lpaIsCleansed && $this->lpa->registrationDate < $earliestRegDate) {
            $this->apiFixtures->append(
                ContextUtilities::newResponse(
                    StatusCodeInterface::STATUS_BAD_REQUEST,
                    json_encode(
                        [
                            'title'   => 'Bad request',
                            'details' => 'LPA needs cleansing',
                            'data'    => [
                                'actor_id' => $this->actorUId,
                            ],
                        ]
                    ),
                    self::ADD_OLDER_LPA_CONFIRM
                )
            );

            $this->ui->assertPageAddress('/lpa/request-code/check-answers');
            $this->ui->pressButton('Yes, continue');
        } else {
            $this->apiFixtures->append(
                ContextUtilities::newResponse(
                    StatusCodeInterface::STATUS_OK,
                    json_encode(
                        [
                            'data' => [
                                'donor'       => [
                                    'uId'        => $this->lpa->donor->uId,
                                    'firstnames' => sprintf(
                                        '%s %s',
                                        $this->lpa->donor->firstname,
                                        $this->lpa->donor->middlenames,
                                    ),
                                    'surname'    => $this->lpa->donor->surname,
                                ],
                                'caseSubtype' => $this->lpa->caseSubtype,
                                'lpa-id'      => $this->lpa->uId,
                                'role'        => 'donor',
                            ],
                        ]
                    ),
                    self::ADD_OLDER_LPA_CONFIRM
                )
            );

            $this->ui->assertPageAddress('/lpa/request-code/check-answers');
            $this->ui->pressButton('Yes, continue');
        }
    }

    #[Given('/^I provide my contact details$/')]
    public function iProvideMyContactDetails(): void
    {
        $this->iConfirmDetailsOfTheFoundLpaAreCorrect();
        $this->iAmAskedForMyContactDetails();
        $this->whenIEnterMyTelephoneNumber();
    }

    #[When('/^I confirm that the data is correct and click the confirm and submit button$/')]
    public function iConfirmThatTheDataIsCorrectAndClickTheConfirmAndSubmitButton(): void
    {
        $data = [
            'queuedForCleansing' => true,
        ];

        $this->ui->assertPageAddress('/lpa/add/check-details-and-consent');
        $this->ui->assertElementOnPage('form[name="check_details_and_consent"]');

        $this->assertPageContainsTranslatedText('request-activation-key.check-details.heading-page');

        $this->apiFixtures->append(
            ContextUtilities::newResponse(
                StatusCodeInterface::STATUS_OK,
                json_encode($data),
                self::CLEANSE_LPA_CLEANSE
            )
        );

        // API call for Notify
        $this->apiFixtures->append(ContextUtilities::newResponse(StatusCodeInterface::STATUS_OK, json_encode([])));

        $this->ui->pressButton('workflow_submit');
    }

    #[Then('/^I should expect it within (.*) time$/')]
    public function iShouldExpectItWithin($time): void
    {
        if ($time === '4 weeks') {
            $date = (new DateTime())->modify('+4 weeks')->format('j F Y');

            $this->assertPageContainsTranslatedText('request-activation-key.received.heading-page');
            $this->assertPageContainsTranslatedText(
                'request-activation-key.received.content-what-happens-next',
                ['%date%' => $date],
                context: 'html',
            );
        } else {
            $date = (new DateTime())->modify('+2 weeks')->format('j F Y');
            $this->assertPageContainsTranslatedText('request-activation-key.send-confirmation.heading-page');
            $this->ui->assertPageContainsText('You should get the letter by ' . $date);
        }
    }

    #[Given('/^I provide the additional details asked$/')]
    public function iProvideTheAdditionalDetailsAsked(): void
    {
        $this->iConfirmThatIAmThe('Donor');
        $this->iProvideTheAttorneyDetails();
        $this->iSelectThatICannotTakeCalls();
    }

    #[When('/^I do not provide required entries for (.*) (.*) (.*) on the LPA$/')]
    public function iDoNotProvideRequiredEntriesForAddressPage($address_line_1, $town, $address_as_on_lpa): void
    {
        $this->ui->assertPageAddress('/lpa/add/actor-address');
        $this->ui->fillField('actor_address_1', $address_line_1);
        $this->ui->fillField('actor_address_town', $town);
        $this->ui->fillField('actor_address_check_radio', $address_as_on_lpa);

        $this->ui->pressButton('Continue');
    }
}
