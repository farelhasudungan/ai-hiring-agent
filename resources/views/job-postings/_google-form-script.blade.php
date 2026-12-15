const WEBHOOK_URL = {!! json_encode($webhookUrl, JSON_UNESCAPED_SLASHES) !!};
const TOKEN = {!! json_encode($token) !!};

function onFormSubmit(e) {
  const answers = [];
  const files = [];

  e.response.getItemResponses().forEach(function (itemResponse) {
    const item = itemResponse.getItem();
    const value = itemResponse.getResponse();

    if (item.getType() === FormApp.ItemType.FILE_UPLOAD) {
      value.forEach(function (id) {
        const file = DriveApp.getFileById(id);
        let blob = file.getBlob();

        if (blob.getContentType() !== MimeType.PDF) {
          try { blob = file.getAs(MimeType.PDF); } catch (error) {}
        }

        files.push({ question: item.getTitle(), name: file.getName(), mime_type: blob.getContentType(), content: Utilities.base64Encode(blob.getBytes()) });
      });
    } else {
      answers.push({ question: item.getTitle(), answer: answerText(item, value) });
    }
  });

  const response = UrlFetchApp.fetch(WEBHOOK_URL, {
    method: 'post',
    contentType: 'application/json',
    headers: { Authorization: 'Bearer ' + TOKEN },
    payload: JSON.stringify({ response_id: e.response.getId(), respondent_email: e.response.getRespondentEmail() || null, answers: answers, files: files }),
    muteHttpExceptions: true,
  });

  console.log(response.getResponseCode() + ' ' + response.getContentText());

  if (response.getResponseCode() >= 300) {
    throw new Error('The candidate was not imported: ' + response.getContentText());
  }
}

function answerText(item, value) {
  if (!Array.isArray(value)) {
    return value === null || value === undefined ? '' : String(value);
  }

  let rows = null;

  if (item.getType() === FormApp.ItemType.GRID) {
    rows = item.asGridItem().getRows();
  } else if (item.getType() === FormApp.ItemType.CHECKBOX_GRID) {
    rows = item.asCheckboxGridItem().getRows();
  }

  if (rows === null) {
    return value.join(', ');
  }

  return value.map(function (choice, index) {
    return rows[index] + ': ' + (Array.isArray(choice) ? choice.join(', ') : (choice || '-'));
  }).join('; ');
}
