const LABELS = {
  de: {
    error: 'Es ist ein Fehler aufgetreten',
    errorText: 'Bitte versuchen Sie es später noch einmal.',
    formFailed: 'Das Senden hat nicht geklappt. Ihre Eingaben sind noch da, bitte versuchen Sie es noch einmal.',
    formNeedsJavaScript: 'Das Formular braucht JavaScript.',
    formTooLarge: 'Die Dateien sind zusammen zu groß.',
    home: 'Zur Startseite',
    language: 'Sprache',
    mainMenu: 'Hauptmenü',
    notFound: 'Seite nicht gefunden',
    notFoundText: 'Diese Seite gibt es nicht, oder sie ist umgezogen.',
    optional: 'optional',
    preview: 'Vorschau: Diese Seite ist versteckt und nur für die Redaktion sichtbar.',
    skip: 'Zum Inhalt springen',
    video: 'Video laden',
    videoText: 'Beim Laden werden Daten an den Anbieter des Videos übertragen.',
  },
  en: {
    error: 'An error has occurred',
    errorText: 'Please try again later.',
    formFailed: 'Sending did not work. Your entries are still here, please try again.',
    formNeedsJavaScript: 'The form needs JavaScript.',
    formTooLarge: 'The files are too large in total.',
    home: 'To the homepage',
    language: 'Language',
    mainMenu: 'Main menu',
    notFound: 'Page not found',
    notFoundText: 'This page does not exist or has moved.',
    optional: 'optional',
    preview: 'Preview: this page is hidden and only visible to editors.',
    skip: 'Skip to content',
    video: 'Load video',
    videoText: 'Loading it sends data to the provider of the video.',
  },
}

/** Texts of the interface. Everything editors maintain comes from TYPO3. */
export function useLabels() {
  const { currentLocale } = useT3i18n()
  return computed(() => LABELS[currentLocale.value as keyof typeof LABELS] ?? LABELS.de)
}
