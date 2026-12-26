import { getImage } from 'astro:assets';
import type { ImageMetadata } from 'astro';

const WIDTHS = [640, 1024, 1600];
const QUALITY = 70;

export async function coverImage(src: ImageMetadata) {
  const images = await Promise.all(
    WIDTHS.map((width) =>
      getImage({
        src,
        width: Math.min(width, src.width),
        format: 'webp',
        quality: QUALITY,
      }),
    ),
  );

  const unique = images.filter(
    (image, index) => images.findIndex((candidate) => candidate.src === image.src) === index,
  );
  const fallback = unique[unique.length - 1];

  return {
    src: fallback.src,
    srcset: unique.map((image) => `${image.src} ${image.attributes.width}w`).join(', '),
    width: fallback.attributes.width,
    height: fallback.attributes.height,
  };
}

export function pickRandomItem<T>(items: readonly T[]): T {
  return items[Math.floor(Math.random() * items.length)];
}
