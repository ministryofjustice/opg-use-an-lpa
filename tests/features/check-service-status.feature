@viewer @actor @healthcheck
Feature: Check status of the service
  As a developer or CI service,
  I want to access a url to examine the health, version and other metadata,
  So that I can be sure the service is behaving as expected

  @smoke
  Scenario: I want to check the container health
    Given I fetch the health check endpoint "/health-check"
    Then I see JSON output
    And the container is declared healthy

  @smoke
  Scenario Outline: I want to check the service health
    Given I fetch the health check endpoint "<path>"
    Then I see JSON output
    And the service is declared healthy

    Examples:
      | path                  |
      | /health-check/service |
      | /healthcheck          |

  @smoke
  Scenario: I want to check the health of the service dependencies
    Given I fetch the health check endpoint "/health-check/dependencies"
    Then I see JSON output
    And the service dependencies are declared ok

  @smoke
  Scenario: I want to discover the service version
    Given I fetch the health check endpoint "/health-check/service"
    Then I see JSON output
    And it contains a "version" key/value pair
