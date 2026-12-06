## Generated material

The overview film in `Resources/Private/Fixtures/Overview/film/` (added 2026-10-25, music
replaced 2026-12-06) is a screen recording of the ten template sites with narration in a
synthetic voice (an ElevenLabs library voice), produced with ElevenLabs text to speech through
fal.ai (`Build/Film/generate-film-audio.mjs`). It is not a third-party work. The narration
script and timings are in `Build/Film/audio/narration.json`; the voice takes are not
distributed on their own and stay on the machine that renders the film. The music bed is not
generator output and contains no third-party material: the film's own code synthesises it from
the repository alone (`Build/Film/music/synthesiser.mjs`, plain JavaScript, no sample;
`Build/Film/music/check.mjs` measures it).

### Terms of the services, as published

- **ElevenLabs through fal.ai** (model `fal-ai/elevenlabs/tts/multilingual-v2`, marked
  "Commercial use" on its fal.ai model page, read 2026-12-05; the narration only). [fal.ai Terms of Service](https://fal.ai/terms), last updated 8 September 2026:
  "Company does not represent, warrant, or covenant that any Output Content will be original,
  will not infringe rights of any third party (including intellectual property rights), or
  otherwise entitle Company to any intellectual property rights in any Output Content."
  [ElevenLabs Terms of Service (EEA)](https://elevenlabs.io/terms-of-use-eu), last updated
  9 October 2026: "if you access or use our Services through a paid subscription plan (such a
  user, a "Paid User"), you may use the Services for commercial purposes". The
  [Prohibited Use Policy](https://elevenlabs.io/use-policy) (9 October 2026), section 10: "You
  must clearly disclose when people are interacting with AI where required by law or where
  failing to do so would materially mislead them." Applied here: the narration is named as a
  synthetic voice in this file. The films narrate product tours and are not presented as a
  person speaking, so the policy requires no label in the films themselves.
