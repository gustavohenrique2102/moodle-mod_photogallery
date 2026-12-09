@mod @mod_photogallery
Feature: Student photos follow separate groups
  In order to keep each group's photos to the group
  As a student in separate groups
  I only see the photos of my own groups

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Ana       | Alpha    |
      | student2 | Bia       | Beta     |
      | student3 | Caio      | Nogroup  |
    And the following "courses" exist:
      | fullname | shortname | groupmode |
      | Course 1 | C1        | 1         |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | student2 | C1     | student |
      | student3 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
      | student2 | GB    |
    And the following "activities" exist:
      | activity     | name     | course | idnumber | allowsubmissions | requireapproval | groupmode |
      | photogallery | Our team | C1     | G1       | 1                | 0               | 1         |
    And the following "mod_photogallery > submissions" exist:
      | gallery | user     | caption        | alttext            | group | status    |
      | G1      | student1 | Photo of A     | Group A at lunch   | GA    | published |
      | G1      | student2 | Photo of B     | Group B at lunch   | GB    | published |

  Scenario: Students only see the photos of their group
    When I am on the "Our team" "photogallery activity" page logged in as "student1"
    Then I should see "Photo of A"
    And I should not see "Photo of B"
    And I am on the "Our team" "photogallery activity" page logged in as "student2"
    And I should see "Photo of B"
    And I should not see "Photo of A"

  Scenario: A student without a group cannot add photos
    When I am on the "Our team" "photogallery activity" page logged in as "student3"
    Then I should not see "Photo of A"
    And I should not see "Photo of B"
    And I should see "You are not in a group yet, so you cannot add a photo."
