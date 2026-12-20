<?php

class Tag extends Koken
{
    public array $has_many = array(
        'content',
        'album',
        'text'
    );

    public function to_array($params = array())
    {
        $params = array_merge(array('limit_to' => false), $params);

        $data = array(
            'id' => $this->id,
            'title' => $this->name,
            '__koken__' => 'tag',
        );

        $data['counts'] = array(
            'content' => (int) $this->content_count,
            'albums' => (int) $this->album_count,
            'essays' => (int) $this->text_count
        );

        $data['counts']['total'] = $data['counts']['content'] + $data['counts']['albums'] + $data['counts']['essays'];

        $data['url'] = $this->url($params);

        if ($data['url']) {
            list($data['__koken_url'], $data['url']) = $data['url'];
        }

        $koken_url_info = $this->config->item('koken_url_info');
        $base = $koken_url_info->base;

        $data['items'] = $base . 'api.php?/tags/' . $this->id;

        return $data;
    }

    public function listing($params = array())
    {
        $defaults = array(
            'order_by' => 'count',
            'order_direction' => 'DESC',
            'floor' => 1,
            'tags' => false,
            'limit_to' => false,
            'page' => false,
            'limit' => false
        );

        // Only known columns reach SQL; anything else leaves the listing's default
        if (isset($params['limit_to']) && !in_array(str_replace('essay', 'text', rtrim($params['limit_to'], 's')) . '_count', $this->fields)) {
            unset($params['limit_to']);
        }

        $options = array_merge($defaults, $params);
        // where_func() adds some strings to SQL unescaped
        $options['floor'] = (int) $options['floor'];

        if ($options['order_by'] === 'essay_count') {
            $options['order_by'] = 'text_count';
        } elseif ($options['order_by'] === 'title') {
            $options['order_by'] = 'name';
            if (!isset($params['order_direction'])) {
                $options['order_direction'] = 'ASC';
            }
        } elseif (!in_array($options['order_by'], array('count', 'album_count', 'content_count', 'text_count'))) {
            $options['order_by'] = 'count';
        }

        if ($options['limit_to']) {
            $count_col = str_replace('essay', 'text', rtrim($options['limit_to'], 's')) . '_count';
            if (!in_array($options['order_by'], array('last_used', 'name'))) {
                $options['order_by'] = $count_col;
            }

            $this->where($count_col . ' >=', $options['floor']);
        } else {
            $this->where_func('', array('@content_count', '+', '@text_count',  '+',  '@album_count', '>=', $options['floor']), null);
        }

        $final = $this->paginate($options);

        if ($options['order_by'] === 'count') {
            $this->order_by_func('', array('@content_count', '+', '@text_count',  '+',  '@album_count'), $options['order_direction']);
        } else {
            $this->order_by($options['order_by'] . ' ' . $options['order_direction']);
        }

        // If count based order, add secondary sort to break ties
        if (str_contains($options['order_by'], 'count')) {
            $this->order_by('name ASC');
        }

        $data = $this->get_iterated();

        if (!$options['limit']) {
            $final['per_page'] = $data->result_count();
            $final['total'] = $data->result_count();
        }

        $final['tags'] = [];
        foreach ($data as $tag) {
            $final['tags'][] = $tag->to_array($options);
        }
        return $final;
    }
}

/* End of file trash.php */
/* Location: ./application/models/trash.php */
