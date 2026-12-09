@mod @mod_photogallery
Feature: Students share photos in a gallery moderated by the teacher
  In order to show the class what students made
  As a teacher
  I need students to add photos that I can approve or send back

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tina      | Teacher  |
      | student1 | Sam       | Student  |
      | student2 | Pat       | Peer     |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity     | name        | course | idnumber | allowsubmissions | requireapproval | maxpersubmitter |
      | photogallery | Class trip  | C1     | G1       | 1                | 1               | 2               |
    And the following "mod_photogallery > submissions" exist:
      | gallery | user     | caption           | alttext                    | status    |
      | G1      | student1 | Photo by Sam      | Sam at the museum door     | pending   |
      | G1      | student2 | Photo by Pat      | Pat next to a dinosaur     | published |

  Scenario: A student sees published photos and their own photo waiting for approval
    When I am on the "Class trip" "photogallery activity" page logged in as "student1"
    Then I should see "Photo by Sam"
    And I should see "Waiting for approval"
    And I should see "Photo by Pat"
    And I am on the "Class trip" "photogallery activity" page logged in as "student2"
    And I should see "Photo by Pat"
    And I should not see "Photo by Sam"

  Scenario: A teacher approves a photo and the class can see it
    Given I am on the "Class trip" "photogallery activity" page logged in as "teacher1"
    And I follow "Class photos"
    When I press "Approve Sam Student"
    Then I should see "Photos approved: 1."
    And I am on the "Class trip" "photogallery activity" page logged in as "student2"
    And I should see "Photo by Sam"

  Scenario: A teacher sends a photo back with a comment
    Given I am on the "Class trip" "photogallery activity" page logged in as "teacher1"
    And I follow "Class photos"
    When I set the field "What should Sam Student change?" to "Please crop the photo."
    And I press "Return photo Sam Student"
    Then I should see "The photo was returned to the student."
    And I am on the "Class trip" "photogallery activity" page logged in as "student1"
    And I should see "Returned for changes"
    And I should see "Please crop the photo."
    And I am on the "Class trip" "photogallery activity" page logged in as "student2"
    And I should not see "Photo by Sam"

  Scenario: A teacher prepares the gallery download in the background
    Given I am on the "Class trip" "photogallery activity" page logged in as "teacher1"
    And I follow "Download photos (ZIP)"
    When I press "Prepare ZIP file"
    Then I should see "Your download is being prepared"
    And I run all adhoc tasks
    And I reload the page
    And I should see "Download ZIP file"
    And I should see "Prepare again with the current photos"

  Scenario: A prepared download is withdrawn when a photo in it is returned
    Given I am on the "Class trip" "photogallery activity" page logged in as "teacher1"
    And I follow "Download photos (ZIP)"
    And I press "Prepare ZIP file"
    And I run all adhoc tasks
    And I reload the page
    And I should see "Download ZIP file"
    And I am on the "Class trip" "photogallery activity" page
    And I follow "Class photos"
    And I follow "Published (1)"
    When I set the field "What should Pat Peer change?" to "Please add a caption."
    And I press "Return photo Pat Peer"
    And I am on the "Class trip" "photogallery activity" page
    And I follow "Download photos (ZIP)"
    Then I should not see "Download ZIP file"
    And I should see "Prepare ZIP file"
