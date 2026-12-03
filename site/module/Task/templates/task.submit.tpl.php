<article class="container">
    <h3 class="header row">Submit solution: <!-- task-name --></h3>
    <div class="body row">
        <form method="post" action="/?q=task/submit/<!-- task-id -->" enctype="multipart/form-data">
            <fieldset>
                <legend>Upload your solution</legend>
                <table class='u-full-width'>
                    <tr>
                        <td>
                            <label for="solution">Select file</label>
                        </td>
                        <td>
                            <input type="file" name="solution" id="solution" accept=".cpp,.cxx,.py,.java" required />
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2">
                            <small>Allowed extensions: .cpp, .cxx, .py, .java</small>
                        </td>
                    </tr>
                </table>
            </fieldset>
            <input type="submit" value="Submit" class="button-primary" />
            <a href="/?q=task/view/<!-- task-id -->" class="button">Cancel</a>
        </form>
    </div>
</article>
